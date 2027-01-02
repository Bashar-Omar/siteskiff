<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Archive {
	public function temp_root(): string {
		$dir = realpath( sys_get_temp_dir() );
		if ( ! $dir || ! LocalFiles::writable( $dir ) || ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$web = array( ABSPATH, WP_CONTENT_DIR, \SiteSkiff\LocalFiles::documentRoot( $_SERVER ) );
		foreach ( $web as $root ) {
			if ( $root && realpath( $root ) && str_starts_with( strtolower( $dir . DIRECTORY_SEPARATOR ), strtolower( realpath( $root ) . DIRECTORY_SEPARATOR ) ) ) {
				return '';
			}
		}
		return $dir;
	}

	public function build( array $items, string $file ): void {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file, \ZipArchive::CREATE | \ZipArchive::EXCL ) ) {
			throw new \RuntimeException();
		}
		$hashes = array();
		$skips  = 0;
		$total  = 0;
		foreach ( $items as $key => $item ) {
			$base = $item['path'];
			$list = is_dir( $base ) ? new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS )
			) : array( new \SplFileInfo( $base ) );
			foreach ( $list as $entry ) {
				$path = $entry->getPathname();
				$name = $key . wp_normalize_path( substr( $path, strlen( $base ) ) );
				if ( $entry->isLink() || ! $entry->isFile() || preg_match( '~(?:^|/)\.|[\x00-\x1f:]|(?:^|/)(wp-config\.php|error_log)$|\.(?:sql|bak|pem|key|log|zip|tar|gz|wpress|ssk|ssdb|ssx)$~i', $name ) ) {
					++$skips;
					continue;
				}
				$total += $entry->getSize();
				if ( $total > 25165824 || $entry->getSize() < 0 || $entry->getRealPath() !== $path || $entry->getSize() > 8388608 || count( $hashes ) >= 12000 || isset( $hashes[ $name ] ) ) {
					throw new \RuntimeException();
				}
				$data = file_get_contents( $path, false, null, 0, 8388609 );
				if ( false === $data || strlen( $data ) !== $entry->getSize() || ! $zip->addFromString( $name, $data ) ) {
					throw new \RuntimeException();
				}
				$hashes[ $name ] = hash( 'sha256', $data );
			}
		}
		$manifest = wp_json_encode( array( 'format' => 'siteskiff-components/0', 'skipped' => $skips, 'sha256' => $hashes ), JSON_UNESCAPED_SLASHES );
		if ( ! $hashes || ! $manifest || ! $zip->addFromString( 'manifest.json', $manifest ) || ! $zip->close() ) {
			throw new \RuntimeException();
		}
	}
}
