<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Local prerequisites only. No remote calls, credentials, site identifiers or paths. */
final class HostChecks {
	public static function inspect( array $doctor ): array {
		$https = str_starts_with( site_url(), 'https://' ) && str_starts_with( admin_url(), 'https://' );
		$peer = false;
		try {
			Peer\Endpoint::site( site_url() );
			$peer = true;
		} catch ( \RuntimeException ) {
			// A valid site may still be unsuitable for a direct public peer.
		}
		return self::evaluate( array(
			'storage' => $doctor['storage'], 'zip' => $doctor['zip'], 'mysqli' => extension_loaded( 'mysqli' ),
			'export' => current_user_can( 'export' ), 'import' => current_user_can( 'import' ),
			'upload' => 0 < Import\Inbox::upload_limit( wp_max_upload_size() ), 'https' => $https,
			'sodium' => extension_loaded( 'sodium' ), 'drive_settings' => Drive\Controller::has_settings(),
			'outbound' => ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL,
			'peer_url' => $peer, 'curl_multi' => function_exists( 'curl_multi_init' ),
			'dns' => function_exists( 'dns_get_record' ),
			'isolated' => in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ),
		) );
	}

	public static function evaluate( array $facts ): array {
		$required = array(
			'snapshot' => array( 'storage' ),
			'portable' => array( 'storage', 'zip', 'mysqli', 'export' ),
			'upload' => array( 'storage', 'zip', 'export', 'import', 'upload' ),
			'peer_pull' => array( 'storage', 'zip', 'https', 'peer_url', 'curl_multi', 'dns', 'outbound', 'import', 'export' ),
			'encrypted_export' => array( 'storage', 'zip', 'https', 'sodium', 'import', 'export' ),
			'drive' => array( 'storage', 'https', 'sodium', 'drive_settings', 'outbound', 'import', 'export' ),
			'selective_cli' => array( 'storage', 'zip', 'mysqli', 'isolated', 'import', 'export' ),
		);
		$checks = array();
		foreach ( $required as $key => $names ) {
			$missing = array_values( array_filter( $names, static fn( $name ) => empty( $facts[ $name ] ) ) );
			$checks[ $key ] = array( 'passed' => ! $missing, 'missing' => $missing );
		}
		return $checks;
	}
}
