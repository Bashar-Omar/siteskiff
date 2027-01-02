<?php
namespace SiteSkiff\Lab;

use SiteSkiff\LocalFiles;

defined( 'ABSPATH' ) || exit;

/** Offline operator workflow. This code never switches the source installation. */
final class Replica {
	public static function run( string $action, array $options ): array {
		$start = hrtime( true );
		// The driver setting is process-wide. Never change how subsequent WP-CLI jobs handle SQL errors.
		// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_driver -- Read the prior process flag for guaranteed restoration after this isolated CLI operation.
		$driver = new \mysqli_driver();
		$prior = $driver->report_mode;
		try {
			$driver->report_mode = MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT;
			$result = self::execute( $action, $options );
		} finally {
			$driver->report_mode = $prior;
		}
		return $result + array(
			'elapsed_ms' => (int) round( ( hrtime( true ) - $start ) / 1000000 ),
			'peak_php_bytes' => memory_get_peak_usage( true ),
		);
	}

	private static function execute( string $action, array $options ): array {
		global $wpdb;
		PrivateFile::authorize();
		if ( 'health' === $action ) {
			return ReplicaHealth::inspect();
		}
		PrivateFile::check( is_multisite() ? is_main_network() && is_plugin_active_for_network( 'siteskiff/siteskiff.php' ) :
			current_user_can( 'install_plugins' ) && current_user_can( 'install_themes' ), 'replica_admin' );
		PrivateFile::check( in_array( $action, array( 'plan', 'build', 'resume', 'verify', 'status' ), true ), 'action' );
		PrivateFile::check( ABSPATH . 'wp-content' === WP_CONTENT_DIR && WP_PLUGIN_DIR === WP_CONTENT_DIR . '/plugins'
			&& ! defined( 'UPLOADS' ) && ! defined( 'CUSTOM_USER_TABLE' ) && ! defined( 'CUSTOM_USER_META_TABLE' )
			&& ! get_site_option( 'ms_files_rewriting' ), 'custom_layout' );
		$path = $options['map'] ?? '';
		$map = PrivateFile::read( $path );
		PrivateFile::check( preg_match( '/^[a-z][a-z0-9_-]{2,48}$/D', $map['folder'] ?? '' ) && isset( $map['database'], $map['sites'] ), 'map' );
		PrivateFile::check( ! array_diff( array_keys( $map ), array( 'database', 'folder', 'sites' ) ) && is_array( $map['sites'] ), 'map_fields' );
		$dir = dirname( $path ) . '/' . $map['folder'];
		$stage = $dir . '/pending';
		$ready = $dir . '/ready';
		if ( 'status' === $action ) {
			return self::status( $dir, $map );
		}
		$db = new ReplicaStore( $map['database'], $wpdb->base_prefix, $map['sites'] );
		$db->lock();
		if ( 'verify' === $action ) {
			PrivateFile::check( ! is_link( $dir ) && is_dir( $ready ) && ! is_link( $ready ) && ! is_link( $ready . '/public' ), 'not_ready' );
			$receipt = ReplicaJournal::read( $dir . '/receipt.json' );
			PrivateFile::check( $receipt['root'] === $dir && $receipt['map'] === $map && $receipt['source'] === DB_NAME && $receipt['actor'] === get_current_user_id(), 'context' );
			PrivateFile::check( ! is_link( $ready . '/wp-config.php' ) && hash_file( 'sha256', $ready . '/wp-config.php' ) === $receipt['config']
				&& ReplicaFiles::inventory( $ready . '/public/', false ) === $receipt['files']
				&& $db->scan( false ) === $receipt['tables'], 'replica_changed' );
			return array( 'verified' => true, 'plan' => $receipt['plan'] );
		}
		$resume = 'resume' === $action;
		if ( $resume ) {
			foreach ( array( $dir, $stage, $stage . '/public' ) as $location ) {
				PrivateFile::check( ! is_link( $location ) && is_dir( $location ) && ! ( fileperms( $location ) & 0077 ), 'workspace' );
			}
			PrivateFile::check( ! file_exists( $ready ) && ! is_link( $ready ), 'occupied' );
		} else {
			PrivateFile::check( ! file_exists( $dir ) && ! is_link( $dir ) && ! $db->destinations(), 'occupied' );
		}
		$files = ReplicaFiles::inventory( ABSPATH, true );
		$tables = $db->scan( true );
		$record = array(
			'format' => 2, 'source' => DB_NAME, 'actor' => get_current_user_id(), 'map' => $map,
			'root' => $dir, 'prefix' => $wpdb->base_prefix, 'files' => $files, 'tables' => $tables,
			'user' => getenv( 'SSK_CLONE_USER' ), 'network' => is_multisite() ? get_current_network_id() : 0, 'topology' => $db->map->topology, 'subdomains' => is_multisite() && is_subdomain_install(),
		);
		$plan = hash_hmac( 'sha256', serialize( $record ), wp_salt( 'nonce' ) );
		$summary = array(
			'capacity' => ReplicaSpace::report( dirname( $path ), $files, $db->allocatedBytes() ),
			'plan' => $plan, 'database' => $map['database'], 'folder' => $map['folder'], 'sites' => $map['sites'],
			'files' => $files['files'], 'bytes' => $files['bytes'], 'tables' => count( $tables ), 'rows' => array_sum( array_column( $tables, 'rows' ) ),
		);
		if ( 'plan' === $action ) {
			return $summary;
		}
		PrivateFile::check( true === ( $options['trusted'] ?? false ) && true === ( $options['offline'] ?? false )
			&& hash_equals( $plan, $options['confirm'] ?? '' ), 'confirmation' );
		$batch = $options['batch'] ?? '1000000';
		PrivateFile::check( is_string( $batch ) && preg_match( '/^[1-9][0-9]{0,6}$/D', $batch ), 'batch' );
		$config = self::configuration( $record );
		if ( ! $resume ) {
			PrivateFile::check( $summary['capacity']['fits'], 'low_space' );
			PrivateFile::check( LocalFiles::directory( $dir, 0700 ) && LocalFiles::directory( $stage, 0700 ) && LocalFiles::directory( $stage . '/public', 0700 ), 'workspace' );
			ReplicaJournal::write( $dir . '/started.json', array(
				'actor' => get_current_user_id(), 'source' => DB_NAME, 'root' => $dir, 'map' => $map,
				'plan' => $plan, 'tables' => count( $tables ), 'started' => time(),
			) );
		}
		$journal = new ReplicaJournal( $dir, $plan, $resume );
		PrivateFile::check( ReplicaFiles::inventory( ABSPATH, true, $stage . '/public/', $resume ) === $files
			&& ReplicaFiles::inventory( $stage . '/public/', false ) === $files, 'file_mismatch' );
		$done = $db->copy( $tables, $journal, (int) $batch );
		if ( $done < count( $tables ) ) {
			return $summary + array( 'ready' => false, 'completed' => $done, 'remaining' => count( $tables ) - $done );
		}
		ReplicaSpace::requireBytes( $dir, 0 );
		clearstatcache( true );
		PrivateFile::check( ReplicaFiles::inventory( ABSPATH, true ) === $files, 'source_drift' );
		PrivateFile::check( ReplicaFiles::inventory( $stage . '/public/', false ) === $files, 'file_drift' );
		$db->assertUnchanged( $tables );
		PrivateFile::check( $tables === $db->scan( false ), 'table_mismatch' );
		self::seal( $dir, $record, $plan, $config );
		PrivateFile::check( ! file_exists( $ready ) && ! is_link( $ready ) && LocalFiles::publish( $stage, $ready ), 'promotion' );
		return $summary + array( 'ready' => true );
	}

	private static function status( string $dir, array $map ): array {
		PrivateFile::check( ! is_link( $dir ) && is_dir( $dir ), 'workspace' );
		$run = ReplicaJournal::read( $dir . '/started.json' );
		PrivateFile::check( $run['actor'] === get_current_user_id() && $run['source'] === DB_NAME
			&& $run['root'] === $dir && $run['map'] === $map, 'context' );
		$progress = ReplicaJournal::read( $dir . '/progress.json' );
		PrivateFile::check( $progress['plan'] === $run['plan'], 'changed_plan' );
		$ready = is_dir( $dir . '/ready' ) && ! is_link( $dir . '/ready' );
		if ( $ready ) {
			$receipt = ReplicaJournal::read( $dir . '/receipt.json' );
			PrivateFile::check( $receipt['plan'] === $run['plan'], 'receipt' );
		}
		return array(
			'phase' => $ready ? 'ready' : ( $progress['done'] === $run['tables'] ? 'finalizing' : 'pending' ),
			'completed' => $progress['done'], 'total' => $run['tables'], 'table_in_flight' => null !== $progress['active'],
			'started' => $run['started'], 'workspace_free' => ReplicaSpace::available( $dir ),
		);
	}

	private static function seal( string $dir, array $record, string $plan, string $config ): void {
		$stage = $dir . '/pending';
		$target = $stage . '/wp-config.php';
		$receipt = $dir . '/receipt.json';
		PrivateFile::check( ! is_link( $target ) && ! is_link( $receipt ) &&
			! array_diff( scandir( $stage ), array( '.', '..', 'public', 'wp-config.php' ) ), 'unexpected_files' );
		if ( file_exists( $target ) ) {
			// A previous promotion was interrupted. Accept only its signed, intact configuration.
			$prior = ReplicaJournal::read( $receipt );
			PrivateFile::check( $prior['plan'] === $plan && is_file( $target ) && ! ( fileperms( $target ) & 0077 )
				&& hash_file( 'sha256', $target ) === $prior['config'], 'config_drift' );
			return;
		}
		$temp = $dir . '/config-' . bin2hex( random_bytes( 12 ) );
		$fp = LocalFiles::open( $temp, 'xb' );
		PrivateFile::check( false !== $fp, 'config' );
		try {
			PrivateFile::check( LocalFiles::permissions( $temp, 0600 ) && LocalFiles::write( $fp, $config )
				&& @fflush( $fp ) && @fsync( $fp ), 'config' );
			ReplicaJournal::write( $receipt, $record + array( 'config' => hash( 'sha256', $config ), 'plan' => $plan ) );
			PrivateFile::check( ! file_exists( $target ) && ! is_link( $target ) && LocalFiles::publish( $temp, $target ), 'config' );
		} finally {
			LocalFiles::close( $fp );
			if ( is_file( $temp ) && ! is_link( $temp ) ) {
				LocalFiles::remove( $temp );
			}
		}
	}

	private static function configuration( array $record ): string {
		$user = getenv( 'SSK_CLONE_USER' );
		$password = getenv( 'SSK_CLONE_PASSWORD' );
		PrivateFile::check( $user && $user !== DB_USER && preg_match( '/^[a-z0-9_]{1,32}$/Di', $user ) && $password
			&& strlen( $password ) >= 16 && ! preg_match( '/[[:cntrl:]]/', $password ), 'clone_user' );
		$name = $record['map']['database'];
		$probe = ReplicaStore::connect( $name, $user, $password );
		$check = $probe->prepare( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=?' );
		$check->execute( array( DB_NAME ) );
		PrivateFile::check( 0 === (int) $check->get_result()->fetch_row()[0], 'shared_access' );
		$main = $record['topology']['main'];
		$route = $record['topology']['routes'][ $main ];
		$settings = array(
			'DB_HOST' => DB_HOST, 'DB_NAME' => $name, 'DB_USER' => $user, 'DB_PASSWORD' => $password,
			'DB_CHARSET' => DB_CHARSET, 'DB_COLLATE' => defined( 'DB_COLLATE' ) ? DB_COLLATE : '',
			'WP_ENVIRONMENT_TYPE' => 'local', 'WP_HTTP_BLOCK_EXTERNAL' => true, 'DISALLOW_FILE_MODS' => true,
			'DISABLE_WP_CRON' => true, 'AUTOMATIC_UPDATER_DISABLED' => true, 'WP_CACHE' => false,
			'SSK_REPLICA_SITES' => $record['map']['sites'],
		);
		if ( $record['network'] ) {
			$settings += array(
				'MULTISITE' => true, 'SUBDOMAIN_INSTALL' => $record['subdomains'], 'DOMAIN_CURRENT_SITE' => $route['domain'],
				'PATH_CURRENT_SITE' => $route['path'], 'SITE_ID_CURRENT_SITE' => $record['network'], 'BLOG_ID_CURRENT_SITE' => $main,
			);
		}
		foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $key ) {
			foreach ( array( '_KEY', '_SALT' ) as $suffix ) {
				$settings[ $key . $suffix ] = bin2hex( random_bytes( 48 ) );
			}
		}
		$php = "<?php\nif ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }\n";
		// Keep values as inert data in a single-line nowdoc, including quotes,
		// backslashes, arrays and booleans. Keys are fixed by the builder above.
		$config = json_encode( array( $settings, $record['prefix'] ), JSON_THROW_ON_ERROR | JSON_HEX_TAG );
		$php .= "\$siteskiff_config = json_decode( <<<'SITESKIFF_CONFIG'\n$config\nSITESKIFF_CONFIG\n, true, 64, JSON_THROW_ON_ERROR );\n";
		$php .= 'foreach ( $siteskiff_config[0] as $siteskiff_name => $siteskiff_value ) { define( $siteskiff_name, $siteskiff_value ); }' . "\n";
		return $php . '$table_prefix = $siteskiff_config[1]; unset( $siteskiff_config, $siteskiff_name, $siteskiff_value );' . "\n"
			. "if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/public/' ); }\nrequire_once ABSPATH . 'wp-settings.php';\n";
	}
}
