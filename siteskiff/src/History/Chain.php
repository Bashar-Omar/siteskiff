<?php
namespace SiteSkiff\History;

use SiteSkiff\LocalFiles;

use SiteSkiff\{Frames,Vault};
use SiteSkiff\Import\Streams;

defined( 'ABSPATH' ) || exit;

/** An immutable frame store and ordered maps. Only the catalog commit publishes a generation. */
final class Chain {
	private const DEPTH = 16;
	private const LIMIT = 100000;

	public function __construct( private Vault $vault ) {}

	private static function check( bool $ok, string $code = 'integrity' ): void {
		if ( ! $ok ) {
			\SiteSkiff\Failure::raise( $code );
		}
	}

	private static function record( array $s, string $id ): array {
		self::check( isset( $s['points'][ $id ] ) && preg_match( '/^[0-9a-f]{32}$/D', $id ), 'missing' );
		return $s['points'][ $id ];
	}

	/** Replay from the root. A reference can only name a frame in the immediate parent. */
	private static function resolve( string $dir, array $s, string $id ): array {
		$line = array();
		while ( $id ) {
			self::check( count( $line ) < self::DEPTH && ! isset( $line[ $id ] ) );
			$point = self::record( $s, $id );
			$line[ $id ] = $point;
			$id = $point['parent'];
		}
		$previous = array();
		foreach ( array_reverse( $line, true ) as $key => $point ) {
			$map = "$dir/$key.map";
			$blocks = "$dir/$key.blocks";
			self::check( ! is_link( $map ) && ! is_link( $blocks ) && is_file( $map ) && is_file( $blocks ) );
			self::check( hash_file( 'sha256', $map ) === $point['map'] && hash_file( 'sha256', $blocks ) === $point['blocks'] );
			$index = array();
			$cursor = 0;
			$fp = Vault::open( $map, 'rb' );
			try {
				while ( false !== ( $row = fgets( $fp, 128 ) ) ) {
					self::check( (bool) preg_match( '/^([0-9a-f]{64}) ([0-9]{1,7})\n$/D', $row, $m ) );
					$hash = $m[1];
					$length = (int) $m[2];
					self::check( ! isset( $index[ $hash ] ) && count( $index ) < self::LIMIT );
					if ( 0 === $length ) {
						self::check( isset( $previous[ $hash ] ) );
						$index[ $hash ] = $previous[ $hash ];
					} else {
						self::check( $length >= 42 && $length <= Frames::BLOCK + 65572 );
						$index[ $hash ] = array( $key, $cursor, $length );
						$cursor += $length;
					}
				}
				self::check( feof( $fp ) && $cursor === filesize( $blocks ) && count( $index ) === $point['frames'] );
			} finally {
				LocalFiles::close( $fp );
			}
			$previous = $index;
		}
		return $previous;
	}

	public function add( $source, string $head, bool $base = false ): array {
		return $this->vault->locked( static function ( $dir, $s ) use ( $source, $head, $base ) {
			$s ??= array( 'version' => 1, 'points' => array() );
			$latest = array_key_last( $s['points'] ) ?? '';
			self::check( $head === $latest, 'stale' );
			$parent = $base || ( $s['points'][ $latest ]['depth'] ?? 0 ) >= self::DEPTH ? '' : $latest;
			$prior = self::resolve( $dir, $s, $parent );
			$id = bin2hex( random_bytes( 16 ) );
			$map = "$dir/$id.map";
			$data = "$dir/$id.blocks";
			$committed = false;
			try {
				$out = Vault::open( $data, 'xb' );
				$list = Vault::open( $map, 'xb' );
				$context = hash_init( 'sha256' );
				self::check( rewind( $source ) && Frames::MAGIC === fgets( $source, 64 ) );
				hash_update( $context, Frames::MAGIC );
				$frames = $reused = 0;
				do {
					$offset = ftell( $source );
					[ $meta ] = Frames::read( $source );
					$length = ftell( $source ) - $offset;
					self::check( ++$frames <= self::LIMIT && 0 === fseek( $source, $offset ) );
					$bytes = stream_get_contents( $source, $length );
					self::check( $length === strlen( $bytes ) );
					hash_update( $context, $bytes );
					$hash = hash( 'sha256', $bytes );
					if ( isset( $prior[ $hash ] ) ) {
						++$reused;
						$length = 0;
					} else {
						Vault::write( $out, $bytes );
					}
					Vault::write( $list, "$hash $length\n" );
				} while ( empty( $meta['end'] ) );
				self::check( '' === stream_get_contents( $source, 1 ) && feof( $source ) && $meta['parts'] + 1 === $frames && $meta['files'] > 0 );
				Vault::sync( $out );
				Vault::sync( $list );
				$point = array(
					'id' => $id, 'at' => time(), 'parent' => $parent, 'depth' => 1 + ( $s['points'][ $parent ]['depth'] ?? 0 ),
					'frames' => $frames, 'reused' => $reused, 'size' => ftell( $source ), 'stored' => ftell( $list ) + ftell( $out ),
					'digest' => hash_final( $context ), 'map' => hash_file( 'sha256', $map ), 'blocks' => hash_file( 'sha256', $data ),
					'count' => $meta['files'], 'skipped' => $meta['skipped'],
				);
				$s['points'][ $id ] = $point;
				self::resolve( $dir, $s, $id );
				Vault::checkpoint( $dir, $s );
				$committed = true;
				return $point;
			} finally {
				foreach ( array( $out ?? null, $list ?? null ) as $fp ) {
					if ( is_resource( $fp ) ) {
						LocalFiles::close( $fp );
					}
				}
				if ( ! $committed ) {
					foreach ( array( $map, $data ) as $path ) {
						if ( is_file( $path ) ) {
							LocalFiles::remove( $path );
						}
					}
				}
			}
		} );
	}

	public function status(): array {
		return $this->vault->locked( static function ( $dir, $s ) {
			$points = $s['points'] ?? array();
			$parents = array_column( $points, 'parent' );
			foreach ( $points as $id => &$record ) {
				$record['protected'] = in_array( $id, $parents, true );
			}
			return array( 'points' => array_reverse( array_values( $points ) ), 'drill' => $s['drill'] ?? null );
		} );
	}

	public function prune( string $id ): void {
		$this->vault->locked( static function ( $dir, $s ) use ( $id ) {
			self::record( $s ?? array(), $id );
			self::check( ! in_array( $id, array_column( $s['points'], 'parent' ), true ), 'referenced' );
			unset( $s['points'][ $id ] );
			Vault::checkpoint( $dir, $s );
			foreach ( array( 'blocks', 'map' ) as $suffix ) {
				self::check( LocalFiles::remove( "$dir/$id.$suffix" ), 'cleanup' );
			}
		} );
	}

	/** Never stream an unverified prefix. Drill writes a real recovered snapshot in the private slot. */
	public function recover( string $id, ?callable $consume = null ): array {
		return $this->vault->locked( static function ( $dir, $s ) use ( $id, $consume ) {
			$point = self::record( $s ?? array(), $id );
			$start = hrtime( true );
			$inputs = array();
			$path = "$dir/recovery.tmp";
			$ok = false;
			try {
				self::check( function_exists( 'disk_free_space' ) && disk_free_space( $dir ) > $point['size'] + 16777216, 'space' );
				$index = self::resolve( $dir, $s, $id );
				$out = Vault::open( $path, 'w+b' );
				Vault::write( $out, Frames::MAGIC );
				foreach ( $index as $hash => [ $key, $offset, $length ] ) {
					$fp = $inputs[ $key ] ??= Vault::open( "$dir/$key.blocks", 'rb' );
					self::check( 0 === fseek( $fp, $offset ) );
					$bytes = stream_get_contents( $fp, $length );
					self::check( strlen( $bytes ) === $length && hash( 'sha256', $bytes ) === $hash );
					Vault::write( $out, $bytes );
				}
				Vault::sync( $out );
				self::check( ftell( $out ) === $point['size'] && hash_file( 'sha256', $path ) === $point['digest'] );
				Streams::files( $path, array(
					'scope' => array( 'include' => array( 'plugins', 'themes', 'uploads', 'languages', 'mu-plugins' ) ),
					'streams' => array( 'files' => $point ),
				) );
				$ok = true;
				if ( $consume ) {
					rewind( $out );
					$consume( $out, $point );
				}
			} finally {
				foreach ( $inputs as $fp ) {
					LocalFiles::close( $fp );
				}
				if ( isset( $out ) ) {
					LocalFiles::close( $out );
				}
				if ( is_file( $path ) ) {
					LocalFiles::remove( $path );
				}
				$result = array( 'id' => $id, 'ok' => $ok, 'at' => time(), 'ms' => (int) ceil( ( hrtime( true ) - $start ) / 1000000 ), 'files' => $point['count'], 'bytes' => $point['size'] );
				if ( ! $consume ) {
					$s['drill'] = $result;
					Vault::checkpoint( $dir, $s );
				}
			}
			return $result;
		} );
	}
}
