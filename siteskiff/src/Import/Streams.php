<?php
namespace SiteSkiff\Import;

use SiteSkiff\LocalFiles;
use SiteSkiff\{Vault,Frames};

defined( 'ABSPATH' ) || exit;

final class Streams {
	public static function check( $ok ): void {
		if ( ! $ok ) {
			throw new \RuntimeException( 'invalid_package' );
		}
	}

	/** Consumers get logical records only. DDL is never interpreted. */
	public static function rows( string $path, array $manifest, callable $on_row, ?callable $on_schema = null ): array {
		$fp = Vault::open( $path, 'rb' );
		$hash = hash_init( 'sha256' );
		$counts = array();
		$table = null;
		$prefix = null;
		try {
			while ( false !== ( $line = fgets( $fp, 16777217 ) ) ) {
				self::check( str_ends_with( $line, "\n" ) );
				$r = json_decode( $line, true, 12, JSON_THROW_ON_ERROR );
				$type = $r['type'] ?? '';
				if ( null === $prefix ) {
					$prefix = $r['prefix'] ?? '';
					self::check( 'header' === $type && 'ssdb/1' === $r['format'] && 'innodb-snapshot' === $r['consistency'] && 'UTC' === $r['timezone'] &&
						preg_match( '/^[a-z0-9_]{1,64}$/iD', $prefix ) && $r['tables'] === $manifest['scope']['tables'] );
				} elseif ( 'table' === $type ) {
					$table = $r['name'];
					self::check( is_string( $table ) && str_starts_with( $table, $prefix ) && preg_match( '/^[a-zA-Z0-9_]{1,64}$/D', $table ) &&
						! isset( $counts[ $table ] ) && $table === ( $manifest['scope']['tables'][ count( $counts ) ] ?? null ) );
					$logical = substr( $table, strlen( $prefix ) );
					$columns = array_column( $r['columns'], 'name' );
					self::check( $logical && $columns && count( $columns ) === count( $r['columns'] ) && count( array_unique( $columns ) ) === count( $columns ) );
					foreach ( $columns as $column ) {
						self::check( is_string( $column ) && '' !== $column && strlen( $column ) <= 256 );
					}
					$counts[ $table ] = 0;
					if ( $on_schema ) {
						$on_schema( $logical, $columns, $r );
					}
				} elseif ( 'row' === $type ) {
					self::check( $table && array_is_list( $r['values'] ) && count( $r['values'] ) === count( $columns ) );
					$values = array();
					foreach ( $r['values'] as $cell ) {
						self::check( null === $cell || is_string( $cell ) );
						$value = null === $cell ? null : base64_decode( $cell, true );
						self::check( false !== $value );
						$values[] = $value;
					}
					$on_row( $logical, array_combine( $columns, $values ), $prefix );
					++$counts[ $table ];
				} elseif ( 'end' === $type ) {
					$receipt = $manifest['streams']['database'];
					self::check( $counts && $counts === $r['rows'] && $counts === $receipt['rows'] && $r['sha256'] === $receipt['records_sha256'] &&
						hash_final( $hash ) === $r['sha256'] && '' === stream_get_contents( $fp, 1 ) );
					return array( 'prefix' => $prefix, 'counts' => $counts );
				} else {
					self::check( false );
				}
				hash_update( $hash, $line );
			}
			throw new \RuntimeException( 'invalid_package' );
		} finally {
			LocalFiles::close( $fp );
		}
	}

	public static function files( string $path, array $manifest, ?callable $on_block = null ): array {
		$fp = Vault::open( $path, 'rb' );
		$offset = $parts = $total = 0;
		$seen = array();
		$active = null;
		$roots = array_flip( $manifest['scope']['include'] );
		try {
			self::check( Frames::MAGIC === fgets( $fp, 64 ) );
			while ( true ) {
				[ $m, $length, $payload ] = Frames::read( $fp );
				if ( true === ( $m['end'] ?? false ) ) {
					$receipt = $manifest['streams']['files'];
					self::check( $seen && ! $length && ! $active && count( $seen ) === $m['files'] && $m['files'] === $receipt['count'] &&
						$m['bytes'] === $total && $m['parts'] === $parts && $m['skipped'] === $receipt['skipped'] && '' === stream_get_contents( $fp, 1 ) );
					return array( 'files' => count( $seen ), 'bytes' => $total );
				}
				$name = $m['name'];
				self::check( is_string( $name ) && strlen( $name ) <= 4096 && is_int( $m['size'] ) && $m['size'] >= 0 &&
					$m['offset'] === $offset && is_int( $m['raw'] ) && $m['raw'] >= 0 && $m['raw'] <= Frames::BLOCK && ( $m['raw'] || ! $m['size'] ) );
				if ( null === $active ) {
					$pieces = explode( '/', $name );
					self::check( count( $pieces ) >= 2 && count( $pieces ) <= 130 && in_array( $pieces[0], array( 'themes', 'plugins', 'uploads', 'languages', 'mu-plugins' ), true ) &&
						( isset( $roots[ $pieces[0] ] ) || isset( $roots[ $pieces[0] . '/' . $pieces[1] ] ) ) );
					foreach ( $pieces as $piece ) {
						self::check( ! preg_match( '/^\.|[. ]$|[<>:"\\\\|?*\x00-\x1f]|^(con|nul|prn|aux|com[1-9]|lpt[1-9])(\..*)?$/iD', $piece ) && '' !== $piece );
					}
					$key = hash( 'sha256', strtolower( $name ), true );
					self::check( ! isset( $seen[ $key ] ) && count( $seen ) < 250000 );
					$seen[ $key ] = true;
					$active = array( $name, $m['size'] );
				}
				self::check( $active === array( $name, $m['size'] ) && in_array( $m['codec'], array( 'deflate', 'store' ), true ) );
				$data = 'store' === $m['codec'] ? $payload : @gzinflate( $payload, Frames::BLOCK );
				self::check( is_string( $data ) && strlen( $data ) === $m['raw'] && $offset + strlen( $data ) <= $m['size'] );
				if ( $on_block ) {
					$on_block( $name, $offset, $m['size'], $data );
				}
				++$parts;
				$total += strlen( $data );
				$offset += strlen( $data );
				self::check( $total <= 68719476736 );
				if ( $offset === $m['size'] ) {
					$active = null;
					$offset = 0;
				}
			}
		} finally {
			LocalFiles::close( $fp );
		}
	}
}
