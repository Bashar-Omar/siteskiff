<?php
/**
 * Plugin Name: SiteSkiff
 * Description: Resumable local file snapshots and component ZIP exports for WordPress. Includes an experimental InnoDB exporter for single sites.
 * Version: 0.3.0-alpha.1
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: siteskiff
 */
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

if ( is_multisite() || ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
	return;
}
register_deactivation_hook( __FILE__, static function () {
	wp_unschedule_hook( 'siteskiff_expire' );
} );

( static function () {
	foreach ( array( 'Catalog', 'FolderBrowser', 'Archive', 'FileFilter', 'Vault', 'Inventory', 'Frames', 'Engine', 'JobController', 'Database/Stream', 'Database/Capture', 'Database/Controller', 'Admin' ) as $unit ) {
		require_once __DIR__ . '/src/' . $unit . '.php';
	}
	$catalog = new Catalog();
	$jobs = new JobController( $catalog );
	add_action( 'siteskiff_expire', static function ( $user_id ) use ( $jobs ) {
		$jobs->cleanup( (int) $user_id );
	} );
	$database = new Database\Controller( $jobs );
	if ( is_admin() ) {
		add_action( 'admin_post_siteskiff_database', array( $database, 'download' ) );
		( new Admin( $catalog, new Archive(), $jobs, $database ) )->register();
		add_action( 'wp_ajax_siteskiff_job', array( $jobs, 'ajax' ) );
		add_action( 'admin_post_siteskiff_stream', array( $jobs, 'stream' ) );
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command( 'siteskiff db-list', static function () use ( $database ) {
			try {
				\WP_CLI::line( wp_json_encode( array_values( $database->catalog() ) ) );
			} catch ( \Throwable $error ) {
				\WP_CLI::error( 'Database catalog unavailable. Check permissions and mysqli.' );
			}
		} );
		\WP_CLI::add_command( 'siteskiff db-export', static function ( $args, $assoc ) use ( $database ) {
			if ( ! isset( $assoc['private-output'] ) || ( function_exists( 'stream_isatty' ) && stream_isatty( STDOUT ) ) ) {
				\WP_CLI::error( 'Redirect to a private file and add --private-output.' );
			}
			try {
				$names = explode( ',', $assoc['tables'] ?? '' );
				if ( array( 'all' ) === $names ) {
					$names = array_keys( array_filter( $database->catalog(), static fn( $t ) => $t['enabled'] ) );
				}
				$database->send( $names );
			} catch ( \Throwable $error ) {
				\WP_CLI::error( 'Database export failed. Check selected tables, user and private storage.' );
			}
		} );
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
