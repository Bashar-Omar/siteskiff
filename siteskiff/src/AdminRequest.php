<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** Boundary shared by the four signed-in workspace JSON endpoints. */
final class AdminRequest {
	public static function method(): string {
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		return in_array( $method, array( 'POST', 'GET', 'HEAD' ), true ) ? $method : '';
	}

	/** Read-only panel navigation. A query cannot authorize an operation. */
	public static function queryKey( string $key ): string {
		if ( ! in_array( $key, array( 'view', 'history', 'updated', 'client_setup' ), true ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only panel and notice selection. No GET field authorizes a command.
		$query = wp_unslash( $_GET );
		$value = $query[ $key ] ?? '';
		return is_string( $value ) && sanitize_key( $value ) === $value ? $value : '';
	}

	/** Authenticated upload only. Ignore client names and never persist in Media. */
	public static function upload( array $files, string $field, int $limit ): ?string {
		$file = $files[ $field ] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== ( $file['error'] ?? null )
			|| ! is_int( $file['size'] ?? null ) || $file['size'] < 1 || $file['size'] > $limit
			|| ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return null;
		}
		$contents = file_get_contents( $file['tmp_name'], false, null, 0, $limit + 1 );
		return is_string( $contents ) && strlen( $contents ) === $file['size'] ? $contents : null;
	}

	public static function private_response(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0, must-revalidate' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	public static function verify( string $action, string $field, bool $allowed, ?string &$chunk = null ): array {
		self::private_response();
		// Bind the nonce to the POST body. Never accept the fallback query nonce.
		if ( ! $allowed || 'POST' !== self::method() ) {
			wp_send_json_error( 'denied', 403 );
		}
		$body = wp_unslash( $_POST );
		$nonce = $body[ $field ] ?? null;
		if ( $action !== ( $body['action'] ?? null ) || ! is_string( $nonce ) || strlen( $nonce ) > 64
			|| ! wp_verify_nonce( $nonce, $action ) ) {
			wp_send_json_error( 'denied', 403 );
		}
		// Do not pass credentials or transport fields to the job and storage layers.
		unset( $body[ $field ], $body['action'], $body['_wpnonce'], $body['_ajax_nonce'] );
		// JSON lists are encoded strings. Uploaded chunks travel separately in FILES.
		foreach ( $body as $value ) {
			if ( ! is_string( $value ) ) {
				wp_send_json_error( 'selection', 400 );
			}
		}
		if ( ! preg_match( '/^[a-z][a-z0-9_-]{0,48}$/D', $body['command'] ?? '' ) ) {
			wp_send_json_error( 'selection', 400 );
		}
		if ( 'siteskiff_import' === $action && 'chunk' === $body['command'] ) {
			$chunk = self::upload( $_FILES, 'piece', Import\Inbox::CHUNK );
			if ( null === $chunk ) {
				wp_send_json_error( 'selection', 400 );
			}
		}
		return $body;
	}
}
