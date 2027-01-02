<?php
namespace SiteSkiff;

/** Minimal host services for the cold reader and standalone test fixtures. */
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || defined( 'WPINC' ) ) {
	exit( 2 );
}

final class Offline {
	public static function parts( string $url ): array|false {
		return parse_url( $url );
	}

	public function rmdir( string $path, bool $recursive ): bool {
		return ! $recursive && rmdir( $path );
	}

	public function chmod( string $path, int $mode ): bool {
		return chmod( $path, $mode );
	}

	public function delete( string $path, bool $recursive, string $type ): bool {
		return ! $recursive && 'f' === $type && unlink( $path );
	}
}
