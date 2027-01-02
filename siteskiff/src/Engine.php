<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Engine {
	public function __construct( private Vault $vault, private Inventory $inventory, private ?Portable\Capture $portable = null ) {}

	public function start( array $items, array $filter = array(), ?array $scope = null ): array {
		return $this->vault->locked( function ( $dir, $prior ) use ( $items, $filter, $scope ) {
			if ( $prior ) {
				throw new \RuntimeException( 'existing' );
			}
			if ( $scope && ! $this->portable ) {
				throw new \RuntimeException( 'denied' );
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
				'portable' => null !== $scope, 'scope' => $scope, 'started' => gmdate( 'c' ),
				'filter' => FileFilter::parse( $filter ), 'version' => 1, 'id' => bin2hex( random_bytes( 16 ) ), 'phase' => 'scan',
				'paused' => false, 'error' => '', 'roots' => $roots, 'stack' => array(),
				'files' => 0, 'total' => 0, 'done' => 0, 'bytes' => 0, 'parts' => 0,
				'index_size' => 0, 'cursor' => 0, 'offset' => 0, 'written' => 0,
				'revision' => 0, 'verify_cursor' => 0, 'verify_offset' => 0, 'checked' => 0, 'verified' => 0, 'skipped' => array(), 'examples' => array(),
			);
			Vault::checkpoint( $dir, $s );
			return self::summary( $s );
		} );
	}

	private static function summary( array $s ): array {
		$s['revision'] ??= 0;
		$fields = array( 'portable', 'package_size', 'id', 'revision', 'phase', 'paused', 'error', 'files', 'total', 'done', 'bytes', 'parts', 'written', 'checked', 'skipped', 'examples' );
		$summary = array_intersect_key( $s, array_flip( $fields ) );
		if ( ! empty( $s['portable'] ) ) {
			$summary['tables'] = count( $s['scope']['tables'] );
			$summary['groups'] = $s['scope']['groups'];
		}
		return $summary;
	}

	public function command( string $action, string $id = '', ?int $revision = null ): array {
		return $this->vault->locked( function ( $dir, $s ) use ( $action, $id, $revision ) {
			if ( ! empty( $s['portable'] ) && ! $this->portable ) {
				throw new \RuntimeException( 'denied' );
			}
			if ( 'status' === $action ) {
				return $s ? self::summary( $s ) : array( 'phase' => 'idle' );
			}
			if ( ! $s || ! hash_equals( $s['id'], $id ) ) {
				throw new \RuntimeException( 'stale' );
			}
			$s['revision'] ??= 0;
			if ( null !== $revision && $revision !== $s['revision'] ) {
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
				if ( 'review' === $s['phase'] && ! $s['paused'] ) {
					$s['phase'] = 'capture';
				}
			} elseif ( 'tick' === $action && ! $s['paused'] ) {
				$next = $s;
				try {
					$deadline = microtime( true ) + 1.5;
					switch ( $next['phase'] ) {
						case 'scan':
							$this->inventory->page( $dir, $next, $deadline );
							if ( ! empty( $next['portable'] ) && 'capture' === $next['phase'] ) {
								$next['phase'] = 'review';
								$next['paused'] = true;
							}
							break;
						case 'capture':
							$this->capture( $dir, $next, $deadline );
							break;
						case 'verify':
							$this->verify( $dir, $next, $deadline );
							if ( ! empty( $next['portable'] ) && 'ready' === $next['phase'] ) {
								$next['files_finished'] = gmdate( 'c' );
								$next['files_digest'] = hash_file( 'sha256', $dir . '/snapshot.ssk' );
								$next['phase'] = 'database';
							}
							break;
						case 'database':
							$this->portable->database( $dir, $next );
							break;
						case 'package':
							$this->portable->package( $dir, $next );
							break;
						default:
							throw new \RuntimeException( 'invalid_state' );
					}
					$s = $next;
				} catch ( \Throwable $e ) {
					if ( in_array( $s['phase'], array( 'database', 'package' ), true ) ) {
						$e = new \RuntimeException( 'database' === $s['phase'] ? 'database_failed' : 'package_error' );
					} elseif ( ! $e instanceof \RuntimeException ) {
						throw $e;
					}
					if ( 'io' === $e->getMessage() ) {
						throw $e;
					}
					$s['error'] = $e->getMessage();
					$s['paused'] = true;
				}
			} elseif ( 'tick' !== $action ) {
				throw new \InvalidArgumentException();
			}
			++$s['revision'];
			Vault::checkpoint( $dir, $s );
			if ( ! empty( $s['portable'] ) && 'ready' === $s['phase'] ) {
				Vault::release_staging( $dir );
			}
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
			LocalFiles::close( $file );
			LocalFiles::close( $index );
		}
	}

	private function read_source( string $path, array $stat, int $offset ): string {
		$local = Inventory::inspect( $path );
		if ( ! Inventory::stable( $local, $stat ) || ! is_file( $path ) ) {
			throw new \RuntimeException( 'source_changed' );
		}
		$input = Vault::open( $path, 'rb' );
		try {
			if ( Inventory::identity( fstat( $input ) ) !== $local || 0 !== fseek( $input, $offset ) ) {
				throw new \RuntimeException( 'source_changed' );
			}
			$n = min( Frames::BLOCK, $stat['size'] - $offset );
			$data = $n ? stream_get_contents( $input, $n ) : '';
			if ( false === $data || strlen( $data ) !== $n || Inventory::identity( fstat( $input ) ) !== $local || Inventory::inspect( $path ) !== $local ) {
				throw new \RuntimeException( 'source_changed' );
			}
			return $data;
		} finally {
			LocalFiles::close( $input );
		}
	}

	private static function footer( array $s ): array {
		return array( 'end' => true, 'files' => $s['files'], 'bytes' => $s['bytes'], 'parts' => $s['parts'], 'skipped' => $s['skipped'] );
	}

	private function verify( string $dir, array &$s, float $deadline ): void {
		// Older in-progress checkpoints lack the secondary cursor. Recheck from zero.
		if ( ! isset( $s['verify_cursor'] ) ) {
			$s['checked'] = $s['verified'] = $s['verify_cursor'] = $s['verify_offset'] = 0;
		}
		$file = Vault::open( $dir . '/snapshot.ssk', 'rb' );
		$index = Vault::open( $dir . '/inventory', 'rb' );
		try {
			if ( fstat( $file )['size'] !== $s['written'] || 0 !== fseek( $file, $s['checked'] ) ||
				fstat( $index )['size'] !== $s['index_size'] ) {
				throw new \RuntimeException( 'truncated' );
			}
			if ( ! $s['checked'] && fgets( $file, 64 ) !== Frames::MAGIC ) {
				throw new \RuntimeException( 'corrupt' );
			}
			$start = $s['checked'];
			for ( $i = 0; $i < 250 && microtime( true ) < $deadline && $s['checked'] - $start < 16 * Frames::BLOCK; ++$i ) {
				[ $meta, $stored, $payload ] = Frames::read( $file );
				$s['checked'] = ftell( $file );
				if ( isset( $meta['end'] ) ) {
					if ( $stored || $s['verified'] !== $s['parts'] || $s['checked'] !== $s['written'] ||
						$s['verify_cursor'] !== $s['index_size'] || $s['verify_offset'] || self::footer( $s ) !== $meta ) {
						throw new \RuntimeException( 'corrupt' );
					}
					$s['phase'] = 'ready';
					break;
				}
				if ( 0 !== fseek( $index, $s['verify_cursor'] ) || false === ( $line = fgets( $index ) ) ) {
					throw new \RuntimeException( 'truncated' );
				}
				[ $path, $name, $stat ] = json_decode( $line, true, 8, JSON_THROW_ON_ERROR );
				if ( $meta['name'] !== $name || $meta['size'] !== $stat['size'] || $meta['offset'] !== $s['verify_offset'] ) {
					throw new \RuntimeException( 'corrupt' );
				}
				$raw = 'deflate' === $meta['codec'] ? gzinflate( $payload, Frames::BLOCK ) : $payload;
				if ( false === $raw || strlen( $raw ) !== $meta['raw'] ) {
					throw new \RuntimeException( 'corrupt' );
				}
				if ( $raw !== $this->read_source( $path, $stat, $meta['offset'] ) ) {
					throw new \RuntimeException( 'source_changed' );
				}
				$s['verify_offset'] += strlen( $raw );
				if ( $s['verify_offset'] === $stat['size'] ) {
					$s['verify_cursor'] = ftell( $index );
					$s['verify_offset'] = 0;
				}
				++$s['verified'];
			}
		} finally {
			LocalFiles::close( $file );
			LocalFiles::close( $index );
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
		$this->vault->locked( function ( $dir, $s ) use ( $id, $stream ) {
			if ( ! $s || 'ready' !== $s['phase'] || ! hash_equals( $s['id'], $id ) ) {
				throw new \RuntimeException( 'stale' );
			}
			$bundle = ! empty( $s['portable'] );
			if ( $bundle && ! $this->portable ) {
				throw new \RuntimeException( 'denied' );
			}
			$file = Vault::open( $dir . ( $bundle ? '/site.ssk.zip' : '/snapshot.ssk' ), 'rb' );
			$size = $bundle ? $s['package_size'] : $s['written'];
			try {
				if ( fstat( $file )['size'] !== $size ) {
					throw new \RuntimeException( 'truncated' );
				}
				$stream( $file, $size, $bundle );
			} finally {
				LocalFiles::close( $file );
			}
		} );
	}
}
