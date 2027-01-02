<?php
namespace SiteSkiff\Lab;

use SiteSkiff\LocalFiles;

defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__ ) . '/LocalFiles.php';

final class PrivateFile {
	public const LIMIT = 33554432;

	public static function check( bool $ok, string $reason = 'invalid' ): void {
		if ( ! $ok ) {
			\SiteSkiff\Failure::raise( $reason );
		}
	}

	public static function authorize(): void {
		self::check( defined( 'WP_CLI' ) && WP_CLI && in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ), 'isolated' );
		if ( is_multisite() ) {
			self::check( is_super_admin() && current_user_can( 'manage_network' ) && current_user_can( 'manage_sites' ) && is_main_site(), 'network_admin' );
		}
		foreach ( array( 'manage_options', 'import', 'export', 'edit_others_posts', 'edit_others_pages', 'upload_files', 'manage_categories' ) as $cap ) {
			self::check( current_user_can( $cap ), 'denied' );
		}
	}

	private static function guard( string $path ): void {
		$dir = realpath( dirname( $path ) );
		self::check( $dir && dirname( $path ) === $dir && ! is_link( $path ) && ! ( fileperms( $dir ) & 0077 ), 'private_directory' );
		foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, wp_get_upload_dir()['basedir'], \SiteSkiff\LocalFiles::documentRoot( $_SERVER ) ) as $root ) {
			$root = $root ? realpath( $root ) : false;
			self::check( ! $root || ! str_starts_with( strtolower( $dir . '/' ), strtolower( rtrim( $root, '/' ) . '/' ) ), 'private_directory' );
		}
	}

	public static function read( string $path ): array {
		self::guard( $path );
		self::check( is_file( $path ) && filesize( $path ) <= self::LIMIT, 'size' );
		$json = file_get_contents( $path, false, null, 0, self::LIMIT + 1 );
		self::check( is_string( $json ) && strlen( $json ) <= self::LIMIT );
		return json_decode( $json, true, 20, JSON_THROW_ON_ERROR );
	}

	public static function write( string $path, array $value ): void {
		self::guard( $path );
		$json = json_encode( $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		self::check( strlen( $json ) <= self::LIMIT && ! file_exists( $path ), 'output' );
		$fp = LocalFiles::open( $path, 'xb' );
		self::check( (bool) $fp, 'output' );
		try {
			self::check( LocalFiles::permissions( $path, 0600 ) && LocalFiles::write( $fp, $json ) && fflush( $fp ) && fsync( $fp ), 'output' );
		} catch ( \Throwable $e ) {
			LocalFiles::remove( $path );
			throw $e;
		} finally {
			LocalFiles::close( $fp );
		}
	}
}
