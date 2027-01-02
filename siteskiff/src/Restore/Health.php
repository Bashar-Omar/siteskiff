<?php
namespace SiteSkiff\Restore;
defined( 'ABSPATH' ) || exit;

final class Health {
	public static function probe( array $s ): array {
		$checks = array();
		$targets = array(
			'front' => home_url( '/' ),
			'rest' => rest_url(),
			'login' => site_url( 'wp-login.php' ),
		);
		if ( $s['plan']['images'] ) {
			$targets['media'] = trailingslashit( wp_get_upload_dir()['baseurl'] ) . $s['plan']['images'][0]['relative'];
		}
		foreach ( $targets as $kind => $url ) {
			// Only configured destination hosts. Never follow an imported redirect.
			$host = wp_parse_url( $url, PHP_URL_HOST );
			Tables::guard( in_array( $host, array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ), true ), 'probe_host' );
			$time = time();
			$token = $time . '.' . hash_hmac( 'sha256', 'siteskiff-test-' . $time, wp_salt( 'nonce' ) );
			$response = wp_remote_get( $url, array( 'headers' => array( 'X-SiteSkiff-Probe' => $token ), 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 4194304 ) );
			Tables::guard( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ), 'probe_' . $kind );
			$body = wp_remote_retrieve_body( $response );
			$checks[ $kind ] = match ( $kind ) {
				'login' => str_contains( $body, 'loginform' ),
				'rest' => isset( json_decode( $body, true )['namespaces'] ),
				'media' => str_starts_with( wp_remote_retrieve_header( $response, 'content-type' ), 'image/' ) && '' !== $body,
				default => '' !== trim( $body ) && ! str_contains( $body, 'There has been a critical error' ),
			};
			Tables::guard( $checks[ $kind ], 'probe_' . $kind );
		}
		return $checks;
	}
}
