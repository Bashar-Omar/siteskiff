<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/Failure.php';

/**
 * Local disk operations shared by the plugin and cold recovery CLI.
 * Callers own authorization, path containment and locking. Never accept URLs,
 * follow a leaf link or fall back to a non-atomic copy across devices.
 */
final class LocalFiles {
	private static function local( string $path ): bool {
		return '' !== $path && ! str_contains( $path, "\0" ) && ! str_contains( $path, '://' ) && ! is_link( $path );
	}

	/** The recovery CLI has no web server. Do not trim valid spaces from paths. */
	public static function documentRoot( array $server ): string {
		if ( ! isset( $server['DOCUMENT_ROOT'] ) || '' === $server['DOCUMENT_ROOT'] ) {
			return '';
		}
		// WP adds slashes during bootstrap. The offline reader has no WP helpers.
		$path = $server['DOCUMENT_ROOT'];
		if ( function_exists( 'wp_unslash' ) ) {
			$path = wp_unslash( $path );
		}
		if ( ! is_string( $path ) || preg_match( '/[\x00-\x1f]/', $path ) || str_contains( $path, '://' ) ) {
			throw new \RuntimeException( 'storage' );
		}
		$root = realpath( $path );
		if ( false === $root || ! is_dir( $root ) ) {
			throw new \RuntimeException( 'storage' );
		}
		return $root;
	}

	public static function writable( string $path ): bool {
		return self::local( $path ) && ( function_exists( 'wp_is_writable' ) ? wp_is_writable( $path ) : ( new \SplFileInfo( $path ) )->isWritable() );
	}

	public static function directory( string $path, int $permissions = 0700, bool $recursive = false ): bool {
		if ( ! self::local( $path ) || ! in_array( $permissions, array( 0700, 0755 ), true ) ) {
			return false;
		}
		if ( ! @mkdir( $path, $permissions, $recursive ) ) {
			return false;
		}
		clearstatcache( true, $path );
		$mode = fileperms( $path );
		return false !== $mode && ! is_link( $path ) && is_dir( $path ) && ( 0700 !== $permissions || 0 === ( $mode & 0077 ) );
	}

	public static function open( string $path, string $mode ) {
		if ( ! self::local( $path ) || ! in_array( $mode, array( 'rb', 'r+b', 'xb', 'x+b', 'wb', 'w+b', 'c+b' ), true )
			|| ( file_exists( $path ) && ! is_file( $path ) ) ) {
			return false;
		}
		return @fopen( $path, $mode );
	}

	/** Check the full write, including short writes from a nearly full volume. */
	public static function write( $stream, string $data ): bool {
		$size = strlen( $data );
		$offset = 0;
		while ( $offset < $size ) {
			$count = fwrite( $stream, substr( $data, $offset ) );
			if ( ! $count ) {
				return false;
			}
			$offset += $count;
		}
		return true;
	}

	public static function close( $stream ): void {
		if ( is_resource( $stream ) && ! fclose( $stream ) ) {
			throw new \RuntimeException( 'io' );
		}
	}

	public static function send( string $path ): void {
		$stream = self::open( $path, 'rb' );
		if ( ! $stream ) {
			throw new \RuntimeException( 'io' );
		}
		try {
			if ( false === fpassthru( $stream ) ) {
				throw new \RuntimeException( 'io' );
			}
		} finally {
			self::close( $stream );
		}
	}

	/** Use only the local WP transport, never FTP or a global filesystem session. */
	private static function disk(): \WP_Filesystem_Direct|Offline {
		static $disk;
		if ( ! isset( $disk ) ) {
			if ( ! defined( 'WPINC' ) && class_exists( Offline::class, false ) ) {
				return $disk = new Offline();
			}
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$disk = new \WP_Filesystem_Direct( null );
		}
		return $disk;
	}

	public static function permissions( string $path, int $mode ): bool {
		return self::local( $path ) && is_file( $path ) && in_array( $mode, array( 0600, 0644 ), true ) && self::disk()->chmod( $path, $mode );
	}

	public static function publish( string $pending, string $target ): bool {
		if ( ! self::local( $pending ) || ! self::local( $target ) || $pending === $target ) {
			return false;
		}
		$from = @stat( $pending );
		$to = @stat( dirname( $target ) );
		return $from && $to && $from['dev'] === $to['dev'] && rename( $pending, $target );
	}

	public static function remove( string $path ): bool {
		// Core maps backslashes to separators. Never let that select a different Unix file.
		return self::local( $path ) && ( '\\' === DIRECTORY_SEPARATOR || ! str_contains( $path, '\\' ) )
			&& is_file( $path ) && self::disk()->delete( $path, false, 'f' );
	}

	public static function removeEmpty( string $path ): bool {
		return self::local( $path ) && is_dir( $path ) && rmdir( $path );
	}
}
