<?php
/**
 * Plugin Name: SiteSkiff
 * Description: Resumable local file snapshots and component ZIP exports for WordPress. Experimental, single site only.
 * Version: 0.2.0-alpha.1
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: siteskiff
 */
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

if ( is_multisite() || ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
	return;
}
( static function () {
	foreach ( array( 'Catalog', 'Archive', 'FileFilter', 'Vault', 'Inventory', 'Frames', 'Engine', 'JobController', 'Admin' ) as $unit ) {
		require_once __DIR__ . '/src/' . $unit . '.php';
	}
	$catalog = new Catalog();
	$jobs = new JobController( $catalog );
	if ( is_admin() ) {
		( new Admin( $catalog, new Archive(), $jobs ) )->register();
		add_action( 'wp_ajax_siteskiff_job', array( $jobs, 'ajax' ) );
		add_action( 'admin_post_siteskiff_stream', array( $jobs, 'stream' ) );
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		foreach ( array( 'status', 'doctor' ) as $verb ) {
			\WP_CLI::add_command( 'siteskiff ' . $verb, static function () use ( $jobs, $verb ) {
				try {
					if ( ! JobController::allowed() ) {
						throw new \RuntimeException( 'denied' );
					}
					$result = 'doctor' === $verb ? $jobs->doctor() : $jobs->engine()->command( 'status' );
					unset( $result['examples'] );
					\WP_CLI::line( wp_json_encode( $result ) );
				} catch ( \Throwable $e ) {
					\WP_CLI::line( wp_json_encode( array( 'error' => 'denied' === $e->getMessage() ? 'denied' : 'unavailable' ) ) );
					\WP_CLI::halt( 1 );
				}
			} );
		}
	}
} )();
