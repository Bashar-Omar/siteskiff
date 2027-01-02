<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Bounded depth-first walk. Only one directory and one index page are active. */
final class Inventory {
	public static function identity( array $stat ): array {
		return array_intersect_key( $stat, array_flip( array( 'dev', 'ino', 'size', 'mtime', 'ctime' ) ) );
	}

	/** Device and inode are only comparable inside a single worker's filesystem. */
	public static function stable( array $a, array $b ): bool {
		return $a['size'] === $b['size'] && $a['mtime'] === $b['mtime'];
	}

	public static function inspect( string $path ): array {
		clearstatcache( true, $path );
		$stat = @lstat( $path );
		if ( ! $stat || is_link( $path ) || realpath( $path ) !== $path || ! is_readable( $path ) ) {
			throw new \RuntimeException( 'source_changed' );
		}
		return self::identity( $stat );
	}

	public static function exclusion( string $path, string $name ): ?string {
		if ( is_link( $path ) ) {
			return 'link';
		}
		if ( str_starts_with( $name, '.' ) || ! preg_match( '//u', $name ) || strpbrk( $name, "\\:" ) || preg_match( '/[<>"|?*\x00-\x1f]|[ .]$|^(?:con|nul|prn|aux|com[1-9]|lpt[1-9])(?:\..*)?$/iD', $name ) ) {
			return 'hidden_or_invalid';
		}
		if ( preg_match( '/^(wp-config\.php|error_log|cache|backups?|ai1wm-backups|updraft|siteskiff-.{64})$|\.(sql|bak|pem|key|log|zip|tar|gz|wpress|ssk|ssdb|ssx)$/iD', $name ) ) {
			return 'private_or_generated';
		}
		return is_file( $path ) || is_dir( $path ) ? null : 'special';
	}

	private function add( array &$s, $index, string $path, string $name ): void {
		$stat = self::inspect( $path );
		if ( strlen( $name ) > 4096 || count( $s['stack'] ) >= 128 ) {
			throw new \RuntimeException( 'path_limit' );
		}
		if ( is_dir( $path ) ) {
			$s['stack'][] = array( $path, $name, 0, $stat, '' );
			return;
		}
		if ( ! is_file( $path ) ) {
			throw new \RuntimeException( 'source_changed' );
		}
		if ( ! FileFilter::matches( $s['filter'], $name, $stat ) ) {
			$s['skipped']['filtered'] = 1 + ( $s['skipped']['filtered'] ?? 0 );
			return;
		}
		Vault::write( $index, json_encode( array( $path, $name, $stat ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) . "\n" );
		++$s['files'];
		$s['total'] += $stat['size'];
	}

	public function page( string $dir, array &$s, float $deadline ): void {
		$index = Vault::append_at( $dir . '/inventory', $s['index_size'] );
		$exclusions = ! empty( $s['portable'] ) ? Vault::append_at( $dir . '/exclusions', $s['exclude_size'] ?? 0 ) : null;
		$handles = array();
		try {
			for ( $i = 0; $i < 500 && microtime( true ) < $deadline; ++$i ) {
				if ( ! $s['stack'] ) {
					if ( ! $s['roots'] ) {
						if ( ! $s['files'] ) {
							throw new \RuntimeException( 'empty' );
						}
						$s['phase'] = 'capture';
						break;
					}
					[ $name, $path ] = array_pop( $s['roots'] );
					$this->add( $s, $index, $path, $name );
					continue;
				}
				$top = count( $s['stack'] ) - 1;
				[ $base, $prefix, $offset, $expected ] = $s['stack'][ $top ];
				$handle = $handles[ $top ] ?? null;
				if ( null === $handle ) {
					if ( ! self::stable( self::inspect( $base ), $expected ) || ! ( $handle = @opendir( $base ) ) ) {
						throw new \RuntimeException( 'source_changed' );
					}
					$handles[ $top ] = $handle;
					$digest = '';
					for ( $j = 0; $j < $offset; ++$j ) {
						$seen = readdir( $handle );
						if ( false === $seen ) {
							throw new \RuntimeException( 'source_changed' );
						}
						$digest = hash( 'sha256', $digest . $seen );
					}
					// A worker may enumerate the same directory in a different order.
					if ( isset( $s['stack'][ $top ][4] ) && $s['stack'][ $top ][4] !== $digest ) {
						throw new \RuntimeException( 'source_changed' );
					}
					$s['stack'][ $top ][4] = $digest;
				}
				$leaf = readdir( $handle );
				if ( false === $leaf ) {
					closedir( $handle );
					unset( $handles[ $top ] );
					array_pop( $s['stack'] );
					if ( ! self::stable( self::inspect( $base ), $expected ) ) {
						throw new \RuntimeException( 'source_changed' );
					}
					continue;
				}
				++$s['stack'][ $top ][2];
				$s['stack'][ $top ][4] = hash( 'sha256', $s['stack'][ $top ][4] . $leaf );
				if ( '.' === $leaf || '..' === $leaf ) {
					continue;
				}
				$path = $base . DIRECTORY_SEPARATOR . $leaf;
				$name = $prefix . '/' . $leaf;
				$reason = self::exclusion( $path, $leaf );
				if ( $reason ) {
					if ( $exclusions ) {
						Vault::write( $exclusions, json_encode( array( $name, $reason ), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n" );
					}
					$s['skipped'][ $reason ] = 1 + ( $s['skipped'][ $reason ] ?? 0 );
					if ( count( $s['examples'] ) < 20 && 'hidden_or_invalid' !== $reason ) {
						$s['examples'][] = $name . ' (' . $reason . ')';
					}
					continue;
				}
				$this->add( $s, $index, $path, $name );
			}
			if ( $exclusions ) {
				Vault::sync( $exclusions );
				$s['exclude_size'] = ftell( $exclusions );
			}
			Vault::sync( $index );
			$s['index_size'] = ftell( $index );
		} finally {
			foreach ( $handles as $handle ) {
				closedir( $handle );
			}
			LocalFiles::close( $index );
			if ( $exclusions ) {
				LocalFiles::close( $exclusions );
			}
		}
	}
}
