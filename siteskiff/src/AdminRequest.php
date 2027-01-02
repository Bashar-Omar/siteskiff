<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** Boundary shared by the four signed-in workspace JSON endpoints. */
final class AdminRequest {
	public static function private_response(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0, must-revalidate' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	public static function verify( string $action, string $field, bool $allowed ): array {
		self::private_response();
		// Bind the nonce to the POST body. Never accept the fallback query nonce.
		$body = $_POST;
		$nonce = $body[ $field ] ?? null;
		if ( ! $allowed || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
			|| $action !== ( $body['action'] ?? null )
			|| ! is_string( $nonce ) || strlen( $nonce ) > 64
			|| ( $_REQUEST[ $field ] ?? null ) !== $nonce
			|| ! check_ajax_referer( $action, $field, false ) ) {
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
		return wp_unslash( $body );
	}
}
