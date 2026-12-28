<?php
namespace SiteSkiff\Portable;

defined( 'ABSPATH' ) || exit;

/** Optional offline comparison with a trusted, operator-supplied clean distribution. */
final class CoreInventory {
	private static function files( string $root ): array {
		$files = array();
		foreach ( array( 'wp-admin', 'wp-includes' ) as $tree ) {
			$dir = $root . '/' . $tree;
			if ( ! is_dir( $dir ) || is_link( $dir ) ) {
				throw new \RuntimeException( 'core_reference' );
			}
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->isLink() || ! $file->isFile() ) {
					throw new \RuntimeException( 'core_reference' );
				}
				$files[ substr( $file->getPathname(), strlen( $root ) + 1 ) ] = $file->getPathname();
			}
		}
		foreach ( new \DirectoryIterator( $root ) as $entry ) {
			$name = $entry->getFilename();
			if ( $entry->isFile() && ! $entry->isLink() && ! str_starts_with( $name, '.' ) && 'wp-config.php' !== $name ) {
				$files[ $name ] = $entry->getPathname();
			}
		}
		return $files;
	}

	public static function report( string $root, ?string $reference, string $version ): array {
		$report = array( 'required' => $version, 'comparison' => 'unavailable' );
		if ( ! $reference ) {
			return $report;
		}
		$ref = realpath( $reference );
		if ( ! $ref || $ref === realpath( $root ) || ! is_file( $ref . '/wp-includes/version.php' ) ) {
			throw new \RuntimeException( 'core_reference' );
		}
		$expected = self::files( $ref );
		$actual = self::files( realpath( $root ) );
		$changed = array();
		foreach ( array_intersect_key( $expected, $actual ) as $name => $file ) {
			$hash = hash_file( 'sha256', $file );
			if ( false === $hash || false === ( $local = hash_file( 'sha256', $actual[ $name ] ) ) ) {
				throw new \RuntimeException( 'core_reference' );
			}
			if ( $hash !== $local ) {
				$changed[] = $name;
			}
		}
		$report['comparison'] = 'local-reference';
		$report['missing'] = array_keys( array_diff_key( $expected, $actual ) );
		$report['extra'] = array_keys( array_diff_key( $actual, $expected ) );
		$report['changed'] = $changed;
		return $report;
	}
}
