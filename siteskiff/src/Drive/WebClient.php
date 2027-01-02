<?php
namespace SiteSkiff\Drive;

use SiteSkiff\Vault;
use SiteSkiff\Import\Controller as Import;

defined( 'ABSPATH' ) || exit;

/** Administrator-specific OAuth client, stored in the same private encrypted record as its queue. */
final class WebClient {
	public const MAX_BYTES = 16384;

	public static function enabled(): bool {
		return defined( 'SITESKIFF_DRIVE_HOME' ) && is_string( SITESKIFF_DRIVE_HOME ) && '' !== SITESKIFF_DRIVE_HOME
			&& ! defined( 'SITESKIFF_DRIVE_ID' ) && ! defined( 'SITESKIFF_DRIVE_SECRET' ) && ! defined( 'SITESKIFF_DRIVE_KEY' );
	}

	public static function parse( string $json, string $callback ): array {
		Api::check( strlen( $json ) <= self::MAX_BYTES, 'client' );
		$data = json_decode( $json, true, 8 );
		$web = $data['web'] ?? null;
		Api::check( is_array( $web ) && ! isset( $data['installed'] ) &&
			is_string( $web['client_id'] ?? null ) && preg_match( '/^[a-zA-Z0-9_-]{1,220}\.apps\.googleusercontent\.com$/D', $web['client_id'] )
			&& is_string( $web['client_secret'] ?? null ) && preg_match( '/^[a-zA-Z0-9_-]{8,256}$/D', $web['client_secret'] ), 'client' );
		Api::check( str_starts_with( $callback, 'https://' ) && is_array( $web['redirect_uris'] ?? null )
			&& in_array( $callback, $web['redirect_uris'], true ), 'callback' );
		// Discard metadata, endpoints, file names and all other supplied fields.
		return array( 'id' => $web['client_id'], 'secret' => $web['client_secret'] );
	}

	public static function store(): Store {
		Api::check( self::enabled() && extension_loaded( 'sodium' ) && Import::allowed()
			&& get_current_user_id() > 0 && str_starts_with( site_url(), 'https://' ), 'settings' );
		$dir = SITESKIFF_DRIVE_HOME;
		Api::check( realpath( $dir ) === $dir && is_dir( $dir ) && 0 === ( fileperms( $dir ) & 0077 )
			&& ( ! function_exists( 'posix_geteuid' ) || fileowner( $dir ) === posix_geteuid() ), 'settings' );
		$context = 'siteskiff/drive/web/1|' . site_url() . '|' . get_current_blog_id() . '|' . get_current_user_id();
		$vault = new Vault( $dir, hash_hmac( 'sha256', $context, wp_salt( 'auth' ) ),
			array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, wp_get_upload_dir()['basedir'], $_SERVER['DOCUMENT_ROOT'] ?? '' ) );
		return new Store( $vault, hash_hmac( 'sha256', $context, wp_salt( 'secure_auth' ), true ) );
	}

	public static function ready(): bool {
		try {
			return self::store()->locked( static fn( $state ) => isset( $state['web']['id'], $state['web']['secret'] ) );
		} catch ( \Throwable ) {
			return false;
		}
	}

	public static function save(): void {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! is_ssl() || ! self::enabled() || ! Import::allowed() ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_drive_client' );
		\SiteSkiff\AdminRequest::private_response();
		try {
			$file = $_FILES['client'] ?? array();
			Api::check( UPLOAD_ERR_OK === ( $file['error'] ?? null ) && is_int( $file['size'] ?? null ) && $file['size'] > 0 && $file['size'] <= self::MAX_BYTES &&
				is_string( $file['tmp_name'] ?? null ) &&
				is_uploaded_file( $file['tmp_name'] ), 'client' );
			$client = self::parse( (string) file_get_contents( $file['tmp_name'], false, null, 0, self::MAX_BYTES + 1 ), Controller::redirect() );
			self::store()->locked( static function ( &$state ) use ( $client ) {
				Api::check( ! isset( $state['web'] ) && ! isset( $state['credentials'] ) && ! isset( $state['pending'] ), 'occupied' );
				$state['web'] = $client;
			} );
			$result = 'saved';
		} catch ( \Throwable $e ) {
			$result = in_array( $e->getMessage(), array( 'callback', 'client', 'occupied' ), true ) ? $e->getMessage() : 'settings';
		}
		wp_safe_redirect( admin_url( 'admin.php?page=siteskiff&view=drive&client_setup=' . $result . '#ss-cloud' ), 303 );
		exit;
	}
}
