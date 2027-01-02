<?php
namespace SiteSkiff\Crypto;

use SiteSkiff\LocalFiles;

use SiteSkiff\Vault;
use SiteSkiff\Import\Inspector;

defined( 'ABSPATH' ) || exit;

final class Unlock {
	public static function inspect( Inspector $inspector, string $dir, int $size, string $key, array $target ): array {
		if ( ! function_exists( 'disk_free_space' ) || disk_free_space( $dir ) < 2.1 * $size + 16777216 ) {
			throw new \RuntimeException( 'space' );
		}
		$path = $dir . '/unlocked.bin';
		$in = Vault::open( $dir . '/incoming.bin', 'rb' );
		try {
			$out = Vault::open( $path, 'wb' );
			try {
				Envelope::unseal( $in, $out, $key );
				Vault::sync( $out );
			} finally {
				LocalFiles::close( $out );
			}
			return $inspector->inspect( $dir, $target, true );
		} finally {
			LocalFiles::close( $in );
			if ( is_file( $path ) ) {
				LocalFiles::remove( $path );
			}
		}
	}
}
