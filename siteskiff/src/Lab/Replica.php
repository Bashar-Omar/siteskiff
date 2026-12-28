<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

/** Offline operator workflow. This code never switches the source installation. */
final class Replica {
	public static function run( string $action, array $options ): array {
		global $wpdb;
		PrivateFile::authorize();
		PrivateFile::check( is_multisite() && is_main_network() && is_plugin_active_for_network( 'siteskiff/siteskiff.php' ), 'network_admin' );
		PrivateFile::check( in_array( $action, array( 'plan', 'build', 'verify' ), true ), 'action' );
		PrivateFile::check( ABSPATH . 'wp-content' === WP_CONTENT_DIR && WP_PLUGIN_DIR === WP_CONTENT_DIR . '/plugins'
			&& ! defined( 'UPLOADS' ) && ! defined( 'CUSTOM_USER_TABLE' ) && ! defined( 'CUSTOM_USER_META_TABLE' )
			&& ! get_site_option( 'ms_files_rewriting' ), 'custom_layout' );
		$path = $options['map'] ?? '';
		$map = PrivateFile::read( $path );
		PrivateFile::check( preg_match( '/^[a-z][a-z0-9_-]{2,48}$/D', $map['folder'] ?? '' ) && isset( $map['database'], $map['sites'] ), 'map' );
		$dir = dirname( $path ) . '/' . $map['folder'];
		$stage = $dir . '/pending';
		$ready = $dir . '/ready';
		$db = new ReplicaStore( $map['database'], $wpdb->base_prefix, $map['sites'] );
		$db->lock();
		if ( 'verify' === $action ) {
			PrivateFile::check( ! is_link( $dir ) && is_dir( $ready ) && ! is_link( $ready ) && ! is_link( $ready . '/public' ), 'not_ready' );
			$receipt = PrivateFile::read( $dir . '/receipt.json' );
			$signature = $receipt['signature'] ?? '';
			unset( $receipt['signature'] );
			PrivateFile::check( hash_equals( hash_hmac( 'sha256', serialize( $receipt ), wp_salt( 'nonce' ) ), $signature ), 'receipt' );
			PrivateFile::check( $receipt['root'] === $dir && $receipt['map'] === $map && $receipt['source'] === DB_NAME && $receipt['actor'] === get_current_user_id(), 'context' );
			PrivateFile::check( ! is_link( $ready . '/wp-config.php' ) && hash_file( 'sha256', $ready . '/wp-config.php' ) === $receipt['config']
				&& ReplicaFiles::inventory( $ready . '/public/', false ) === $receipt['files']
				&& $db->scan( false ) === $receipt['tables'], 'replica_changed' );
			return array( 'verified' => true, 'plan' => $receipt['plan'] );
		}
		PrivateFile::check( ! file_exists( $dir ) && ! is_link( $dir ) && ! $db->destinations(), 'occupied' );
		$files = ReplicaFiles::inventory( ABSPATH, true );
		$tables = $db->scan( true );
		$record = array(
			'format' => 1, 'source' => DB_NAME, 'actor' => get_current_user_id(), 'map' => $map,
			'root' => $dir, 'prefix' => $wpdb->base_prefix, 'files' => $files, 'tables' => $tables,
			'user' => getenv( 'SSK_CLONE_USER' ), 'network' => get_current_network_id(), 'topology' => $db->map->topology, 'subdomains' => is_subdomain_install(),
		);
		$plan = hash_hmac( 'sha256', serialize( $record ), wp_salt( 'nonce' ) );
		$summary = array(
			'plan' => $plan, 'database' => $map['database'], 'folder' => $map['folder'], 'sites' => $map['sites'],
			'files' => $files['files'], 'bytes' => $files['bytes'], 'tables' => count( $tables ), 'rows' => array_sum( array_column( $tables, 'rows' ) ),
		);
		if ( 'plan' === $action ) {
			return $summary;
		}
		PrivateFile::check( true === ( $options['trusted'] ?? false ) && true === ( $options['offline'] ?? false )
			&& hash_equals( $plan, $options['confirm'] ?? '' ), 'confirmation' );
		$config = self::configuration( $record );
		PrivateFile::check( mkdir( $dir, 0700 ) && mkdir( $stage, 0700 ) && mkdir( $stage . '/public', 0700 ), 'workspace' );
		PrivateFile::write( $dir . '/started.json', $summary );
		PrivateFile::check( ReplicaFiles::inventory( ABSPATH, true, $stage . '/public/' ) === $files
			&& ReplicaFiles::inventory( $stage . '/public/', false ) === $files, 'file_mismatch' );
		$db->copy( $tables );
		PrivateFile::check( $tables === $db->scan( false ), 'table_mismatch' );
		$fp = fopen( $stage . '/wp-config.php', 'xb' );
		try {
			PrivateFile::check( chmod( $stage . '/wp-config.php', 0600 ) && fwrite( $fp, $config ) === strlen( $config ) && fflush( $fp ), 'config' );
		} finally {
			fclose( $fp );
		}
		$receipt = $record + array( 'config' => hash( 'sha256', $config ), 'plan' => $plan );
		$receipt['signature'] = hash_hmac( 'sha256', serialize( $receipt ), wp_salt( 'nonce' ) );
		PrivateFile::write( $dir . '/receipt.json', $receipt );
		PrivateFile::check( ! file_exists( $ready ) && rename( $stage, $ready ), 'promotion' );
		return $summary + array( 'ready' => true );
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
			'MULTISITE' => true, 'SUBDOMAIN_INSTALL' => $record['subdomains'], 'DOMAIN_CURRENT_SITE' => $route['domain'],
			'PATH_CURRENT_SITE' => $route['path'], 'SITE_ID_CURRENT_SITE' => $record['network'], 'BLOG_ID_CURRENT_SITE' => $main,
		);
		foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $key ) {
			foreach ( array( '_KEY', '_SALT' ) as $suffix ) {
				$settings[ $key . $suffix ] = bin2hex( random_bytes( 48 ) );
			}
		}
		$php = "<?php\nif ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }\n";
		foreach ( $settings as $key => $value ) {
			$php .= "define( '$key', " . var_export( $value, true ) . " );\n";
		}
		return $php . '$table_prefix = ' . var_export( $record['prefix'], true ) . ";\n"
			. "if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/public/' ); }\nrequire_once ABSPATH . 'wp-settings.php';\n";
	}
}
