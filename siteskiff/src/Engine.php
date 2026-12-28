<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Engine {
	public function __construct( private Vault $vault, private Inventory $inventory ) {}

	public function start( array $items, array $filter = array() ): array {
		return $this->vault->locked( function ( $dir, $prior ) use ( $items, $filter ) {
			if ( $prior ) {
				throw new \RuntimeException( 'existing' );
			}
			$roots = array();
			foreach ( $items as $name => $item ) {
				$roots[] = array( $name, $item['path'] );
			}
			if ( ! $roots || PHP_INT_SIZE < 8 ) {
				throw new \InvalidArgumentException();
			}
			Vault::clean( $dir );
			$s = array(
				'filter' => FileFilter::parse( $filter ), 'version' => 1, 'id' => bin2hex( random_bytes( 16 ) ), 'phase' => 'scan',
				'paused' => false, 'error' => '', 'roots' => $roots, 'stack' => array(),
				'files' => 0, 'total' => 0, 'done' => 0, 'bytes' => 0, 'parts' => 0,
				'index_size' => 0, 'cursor' => 0, 'offset' => 0, 'written' => 0,
				'checked' => 0, 'verified' => 0, 'skipped' => array(), 'examples' => array(),
			);
			Vault::checkpoint( $dir, $s );
			return self::summary( $s );
		} );
	}

	private static function summary( array $s ): array {
		$fields = array( 'id', 'phase', 'paused', 'error', 'files', 'total', 'done', 'bytes', 'parts', 'written', 'checked', 'skipped', 'examples' );
		return array_intersect_key( $s, array_flip( $fields ) );
	}

	public function command( string $action, string $id = '' ): array {
		return $this->vault->locked( function ( $dir, $s ) use ( $action, $id ) {
			if ( 'status' === $action ) {
				return $s ? self::summary( $s ) : array( 'phase' => 'idle' );
			}
			if ( ! $s || ! hash_equals( $s['id'], $id ) ) {
				throw new \RuntimeException( 'stale' );
			}
			if ( 'discard' === $action ) {
				Vault::clean( $dir );
				return array( 'phase' => 'idle' );
			}
			if ( 'ready' === $s['phase'] || $s['error'] ) {
				return self::summary( $s );
			}
			if ( 'pause' === $action || 'resume' === $action ) {
				$s['paused'] = 'pause' === $action;
			} elseif ( 'tick' === $action && ! $s['paused'] ) {
				$next = $s;
				try {
					$deadline = microtime( true ) + 1.5;
					switch ( $next['phase'] ) {
						case 'scan':
							$this->inventory->page( $dir, $next, $deadline );
							break;
						case 'capture':
							$this->capture( $dir, $next, $deadline );
							break;
						case 'verify':
							$this->verify( $dir, $next, $deadline );
							break;
						default:
							throw new \RuntimeException( 'invalid_state' );
					}
					$s = $next;
				} catch ( \RuntimeException $e ) {
					if ( 'io' === $e->getMessage() ) {
						throw $e;
					}
					$s['error'] = $e->getMessage();
					$s['paused'] = true;
				}
			} elseif ( 'tick' !== $action ) {
				throw new \InvalidArgumentException();
			}
			Vault::checkpoint( $dir, $s );
			return self::summary( $s );
		} );
	}

	private function capture( string $dir, array &$s, float $deadline ): void {
		$index = Vault::open( $dir . '/inventory', 'rb' );
		$file = Vault::append_at( $dir . '/snapshot.ssk', $s['written'] );
		try {
			if ( fstat( $index )['size'] !== $s['index_size'] || 0 !== fseek( $index, $s['cursor'] ) ) {
				throw new \RuntimeException( 'truncated' );
			}
			if ( ! $s['written'] ) {
				Vault::write( $file, Frames::MAGIC );
			}
			$before = $s['bytes'];
			for ( $i = 0; $i < 250 && $s['bytes'] - $before < 8 * Frames::BLOCK && microtime( true ) < $deadline; ++$i ) {
				$row = fgets( $index );
				if ( false === $row ) {
					if ( $s['done'] !== $s['files'] || $s['total'] !== $s['bytes'] || $s['cursor'] !== $s['index_size'] ) {
						throw new \RuntimeException( 'truncated' );
					}
					Vault::write( $file, Frames::encode( self::footer( $s ) ) );
					$s['phase'] = 'verify';
					break;
				}
				[ $path, $name, $stat ] = json_decode( $row, true, 8, JSON_THROW_ON_ERROR );
				$data = $this->read_source( $path, $stat, $s['offset'] );
				Vault::write( $file, Frames::file( $name, $stat['size'], $s['offset'], $data ) );
				++$s['parts'];
				$s['bytes'] += strlen( $data );
				$s['offset'] += strlen( $data );
				if ( $s['offset'] === $stat['size'] ) {
					$s['offset'] = 0;
					$s['cursor'] = ftell( $index );
					++$s['done'];
				} elseif ( 0 !== fseek( $index, $s['cursor'] ) ) {
					throw new \RuntimeException( 'io' );
				}
			}
			Vault::sync( $file );
			$s['written'] = ftell( $file );
		} finally {
			fclose( $file );
			fclose( $index );
		}
	}

	private function read_source( string $path, array $stat, int $offset ): string {
		if ( Inventory::inspect( $path ) !== $stat || ! is_file( $path ) ) {
			throw new \RuntimeException( 'source_changed' );
		}
		$input = Vault::open( $path, 'rb' );
		try {
			if ( Inventory::identity( fstat( $input ) ) !== $stat || 0 !== fseek( $input, $offset ) ) {
				throw new \RuntimeException( 'source_changed' );
			}
			$n = min( Frames::BLOCK, $stat['size'] - $offset );
			$data = $n ? fread( $input, $n ) : '';
			if ( false === $data || strlen( $data ) !== $n || Inventory::identity( fstat( $input ) ) !== $stat || Inventory::inspect( $path ) !== $stat ) {
				throw new \RuntimeException( 'source_changed' );
			}
			return $data;
		} finally {
			fclose( $input );
		}
	}

	private static function footer( array $s ): array {
		return array( 'end' => true, 'files' => $s['files'], 'bytes' => $s['bytes'], 'parts' => $s['parts'], 'skipped' => $s['skipped'] );
	}

	private function verify( string $dir, array &$s, float $deadline ): void {
		$file = Vault::open( $dir . '/snapshot.ssk', 'rb' );
		try {
			if ( fstat( $file )['size'] !== $s['written'] || 0 !== fseek( $file, $s['checked'] ) ) {
				throw new \RuntimeException( 'truncated' );
			}
			if ( ! $s['checked'] && fgets( $file, 64 ) !== Frames::MAGIC ) {
				throw new \RuntimeException( 'corrupt' );
			}
			$start = $s['checked'];
			while ( microtime( true ) < $deadline && $s['checked'] - $start < 16 * Frames::BLOCK ) {
				[ $meta, $stored ] = Frames::read( $file );
				$s['checked'] = ftell( $file );
				if ( isset( $meta['end'] ) ) {
					if ( $stored || $s['verified'] !== $s['parts'] || $s['checked'] !== $s['written'] || self::footer( $s ) !== $meta ) {
						throw new \RuntimeException( 'corrupt' );
					}
					$s['phase'] = 'ready';
					break;
				}
				++$s['verified'];
			}
		} finally {
			fclose( $file );
		}
	}

	public function expire( int $age ): void {
		$this->vault->locked( static function ( $dir, $s ) use ( $age ) {
			if ( $s && 'ready' !== $s['phase'] && $s['updated'] < time() - $age ) {
				Vault::clean( $dir );
			}
		} );
	}

	public function download( string $id, callable $stream ): void {
		$this->vault->locked( static function ( $dir, $s ) use ( $id, $stream ) {
			if ( ! $s || 'ready' !== $s['phase'] || ! hash_equals( $s['id'], $id ) ) {
				throw new \RuntimeException( 'stale' );
			}
			$file = Vault::open( $dir . '/snapshot.ssk', 'rb' );
			try {
				if ( fstat( $file )['size'] !== $s['written'] ) {
					throw new \RuntimeException( 'truncated' );
				}
				$stream( $file, $s['written'] );
			} finally {
				fclose( $file );
			}
		} );
	}
}
