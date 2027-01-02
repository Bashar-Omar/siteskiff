<?php
/**
 * Plugin Name: SiteSkiff
 * Plugin URI: https://github.com/Bashar-Omar/siteskiff
 * Update URI: https://github.com/Bashar-Omar/siteskiff
 * Author: Bashar Omar
 * Author URI: https://github.com/Bashar-Omar
 * Description: Back up WordPress files and InnoDB tables, transfer packages between sites and schedule encrypted copies to Google Drive. Alpha for test sites.
 * Version: 0.24.0-alpha.1
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: siteskiff
 */
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

// Isolate signed self-checks from incidental WordPress side effects.
if ( isset( $_SERVER['HTTP_X_SITESKIFF_PROBE'] ) && 'production' !== wp_get_environment_type() ) {
	add_action( 'plugins_loaded', static function () {
		$token = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SITESKIFF_PROBE'] ?? '' ) );
		if ( ! preg_match( '/^[0-9]{10}\.[a-f0-9]{64}$/D', $token ) ) {
			return;
		}
		$time = (int) substr( $token, 0, 10 );
		if ( abs( time() - $time ) > 45 || ! hash_equals( $time . '.' . hash_hmac( 'sha256', 'siteskiff-test-' . $time, wp_salt( 'nonce' ) ), $token ) ) {
			return;
		}
		add_filter( 'wp_navigation_should_create_fallback', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'siteskiff_offline' ), PHP_INT_MAX );
		add_filter( 'pre_schedule_event', '__return_false', PHP_INT_MAX );
		remove_action( 'wp_loaded', '_wp_cron' );
		remove_action( 'shutdown', '_wp_cron' );
	}, -100 );
}

// Only the read-only route planner may run in Network Admin.
if ( is_admin() && ! wp_doing_ajax() && in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ) ) {
	require_once __DIR__ . '/src/Language.php';
	require_once __DIR__ . '/src/ReplicaPanel.php';
	ReplicaPanel::register();
}

// Never enable the single-site restore engine on a network.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/src/Import/Rewrite.php';
	foreach ( array( 'PrivateFile', 'ReplicaMap', 'ReplicaSpace', 'ReplicaFiles', 'ReplicaBatch', 'ReplicaStore', 'ReplicaJournal', 'ReplicaHealth', 'Replica', 'Selection', 'Drafts', 'Commerce', 'Command' ) as $siteskiff_unit ) {
		require_once __DIR__ . '/src/Lab/' . $siteskiff_unit . '.php';
	}
	Lab\Command::register();
}

if ( is_multisite() || ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
	return;
}
register_deactivation_hook( __FILE__, static function () {
	wp_unschedule_hook( 'siteskiff_expire' );
	wp_unschedule_hook( 'siteskiff_history_drill' );
	wp_unschedule_hook( 'siteskiff_local_run' );
	wp_unschedule_hook( 'siteskiff_drive_tick' );
	wp_unschedule_hook( 'siteskiff_drive_copy' );
} );

( static function () {
	foreach ( array( 'Catalog', 'FolderBrowser', 'Archive', 'FileFilter', 'Vault', 'Inventory', 'Frames', 'Engine', 'AdminRequest', 'JobController', 'Database/Stream', 'Database/Capture', 'Database/Controller', 'Portable/Review', 'Portable/Planner', 'Portable/CoreInventory', 'Portable/Bundle', 'Portable/Capture', 'Import/Rewrite', 'Import/Streams', 'Import/Inspector', 'Import/Inbox', 'Import/Controller', 'Restore/Tables', 'Restore/Images', 'Restore/Health', 'Restore/Coordinator', 'Restore/Command', 'Schedule/Policy', 'Schedule/Runner', 'Schedule/Admin', 'Peer/Endpoint', 'Peer/Session', 'Peer/Audit', 'Peer/Source', 'Peer/Receiver', 'Peer/Controller', 'Crypto/Envelope', 'Crypto/Unlock', 'Crypto/Download', 'Drive/Api', 'Drive/Store', 'Drive/Delivery', 'Drive/Queue', 'Drive/WebClient', 'Drive/Controller', 'History/Chain', 'History/UpdateGuard', 'History/Controller', 'Language', 'HostChecks', 'Dashboard', 'Admin' ) as $siteskiff_unit ) {
		require_once __DIR__ . '/src/' . $siteskiff_unit . '.php';
	}
	require_once __DIR__ . '/src/PluginDetails.php';
	$catalog = new Catalog();
	$jobs = new JobController( $catalog );
	add_action( 'siteskiff_expire', static function ( $user_id ) use ( $jobs ) {
		$jobs->cleanup( (int) $user_id );
	} );
	$database = new Database\Controller( $jobs );
	$drive = new Drive\Controller( $jobs );
	add_action( Drive\Controller::HOOK, array( $drive, 'cron' ) );
	add_action( Drive\Controller::COPY, array( $drive, 'retry_copy' ), 10, 4 );
	$guard = new History\UpdateGuard( $jobs, $catalog );
	$history = new History\Controller( $jobs, $guard );
	add_filter( 'upgrader_pre_install', array( $guard, 'before' ), 1, 2 );
	add_filter( 'upgrader_post_install', array( $guard, 'after' ), 99, 2 );
	add_action( History\Controller::DRILL, array( $history, 'cron' ) );
	$runner = new Schedule\Runner( $jobs, $database, static function ( $kind, $id, $receipt ) use ( $drive, $history ) {
		$history->scheduled( $kind, $id, $receipt );
		$drive->scheduled( $kind, $id, $receipt );
	} );
	add_action( Schedule\Runner::HOOK, array( $runner, 'cron' ), 10, 2 );
	$transfer = new Peer\Controller( $jobs );
	if ( is_admin() ) {
		PluginDetails::register( __FILE__ );
		add_action( 'admin_post_siteskiff_language', array( Language::class, 'save' ) );
		add_action( 'siteskiff_history_view', array( $history, 'view' ) );
		add_action( 'admin_post_siteskiff_history', array( $history, 'save' ) );
		add_action( 'admin_post_siteskiff_seal', array( new Crypto\Download( $jobs ), 'send' ) );
		add_action( 'wp_ajax_siteskiff_drive', array( $drive, 'ajax' ) );
		add_action( 'admin_post_siteskiff_drive_client', array( Drive\WebClient::class, 'save' ) );
		add_action( 'admin_post_siteskiff_drive_callback', array( $drive, 'callback' ) );
		add_action( 'wp_ajax_siteskiff_pair', array( $transfer, 'ajax' ) );
		add_action( 'wp_ajax_siteskiff_peer', array( $transfer, 'peer' ) );
		add_action( 'wp_ajax_nopriv_siteskiff_peer', array( $transfer, 'peer' ) );
		$settings = new Schedule\Admin( $runner );
		add_action( 'admin_post_siteskiff_schedule', array( $settings, 'save' ) );
		add_action( 'siteskiff_schedule_view', array( $settings, 'view' ) );
		add_action( 'wp_ajax_siteskiff_import', array( new Import\Controller( $jobs ), 'ajax' ) );
		add_action( 'admin_post_siteskiff_database', array( $database, 'download' ) );
		( new Admin( $catalog, new Archive(), $jobs, $database ) )->register();
		add_action( 'wp_ajax_siteskiff_job', array( $jobs, 'ajax' ) );
		add_action( 'admin_post_siteskiff_review', array( $jobs, 'review' ) );
		add_action( 'admin_post_siteskiff_stream', array( $jobs, 'stream' ) );
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command( 'siteskiff history-status', static function () use ( $history ) {
			try {
				\WP_CLI::line( wp_json_encode( $history->status() ) );
			} catch ( \Throwable ) {
				\WP_CLI::error( 'History unavailable.' );
			}
		} );
		\WP_CLI::add_command( 'siteskiff transfer-audit', static function ( $args, $assoc ) use ( $jobs ) {
			if ( $args || $assoc || ! Import\Controller::allowed() ) {
				\WP_CLI::error( 'An authorized administrator and no arguments are required.' );
			}
			try {
				$audit = new Peer\Audit( $jobs->vault( null, 'inbox' ) );
				\WP_CLI::line( wp_json_encode( $audit->verify() ) );
			} catch ( \Throwable $e ) {
				$reason = in_array( $e->getMessage(), array( 'busy', 'not_ready', 'incomplete', 'length', 'receipt', 'digest' ), true )
					? $e->getMessage() : 'unavailable';
				\WP_CLI::error( 'Transfer audit failed: ' . $reason );
			}
		} );
		\WP_CLI::add_command( 'siteskiff transfer-status', static function () use ( $transfer ) {
			try {
				\WP_CLI::line( wp_json_encode( $transfer->status() ) );
			} catch ( \Throwable ) {
				\WP_CLI::error( 'Transfer status unavailable.' );
			}
		} );
		\WP_CLI::add_command( 'siteskiff restore', new Restore\Command( $jobs, $database ) );
		\WP_CLI::add_command( 'siteskiff plan', static function ( $args, $assoc ) use ( $catalog, $database, $jobs ) {
			try {
				if ( ! JobController::allowed() || ! current_user_can( 'export' ) || $args || array_diff_key( $assoc, array( 'recipe' => true ) ) || 'portable' !== ( $assoc['recipe'] ?? 'portable' ) ) {
					throw new \InvalidArgumentException();
				}
				$planner = new Portable\Planner( $catalog, $database );
				\WP_CLI::line( wp_json_encode( $planner->dry_run( $jobs->doctor() ) ) );
			} catch ( \Throwable ) {
				\WP_CLI::line( wp_json_encode( array( 'blockers' => array( 'plan_unavailable' ) ) ) );
				\WP_CLI::halt( 1 );
			}
		} );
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
