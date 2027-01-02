<?php
/** Two disposable sibling schemas on the local CI database only. */
use SiteSkiff\Lab\{ReplicaMap, ReplicaStore, ReplicaJournal};
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
define( 'DB_NAME', 'ssk_replica_' . bin2hex( random_bytes( 6 ) ) );
define( 'DB_HOST', '127.0.0.1:' . ( getenv( 'SSK_TEST_PORT' ) ?: '3306' ) );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', getenv( 'SSK_TEST_PASSWORD' ) ?: '' );
foreach ( array( 'Import/Rewrite', 'Lab/PrivateFile', 'Lab/ReplicaMap', 'Lab/ReplicaJournal', 'Lab/ReplicaBatch', 'Lab/ReplicaStore' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function get_main_site_id() { return 1; }
function get_current_network_id() { return 1; }
define( 'WP_CONTENT_DIR', ABSPATH );
define( 'WP_PLUGIN_DIR', ABSPATH );
function wp_get_upload_dir() { return array( 'basedir' => ABSPATH ); }
function wp_salt( $scheme ) { return 'fixture-salt'; }
function is_multisite() { return true; }
function ensure( bool $ok ) { if ( ! $ok ) { throw new RuntimeException( 'replica fixture failed' ); } }
function blocked( Closure $work, string $reason ) {
	try {
		$work();
	} catch ( RuntimeException $e ) {
		ensure( $e->getMessage() === $reason );
		return;
	}
	throw new RuntimeException( 'accepted ' . $reason );
}
$wpdb = new class {
	public function get_blog_prefix( $id ) { return 1 === $id ? 'wp_' : 'wp_2_'; }
};
$db = ReplicaStore::connect( 'ssk_test', DB_USER, DB_PASSWORD );
$db->query( 'SET SESSION lock_wait_timeout=5' );
$dir = sys_get_temp_dir() . '/replica-' . bin2hex( random_bytes( 8 ) );
mkdir( $dir, 0700 );
$target = 'ssk_clone_' . bin2hex( random_bytes( 6 ) );
$db->query( 'CREATE DATABASE ' . DB_NAME . ' CHARACTER SET utf8mb4' );
$db->query( "CREATE DATABASE $target CHARACTER SET utf8mb4" );
try {
	$db->select_db( DB_NAME );
	$db->query( 'CREATE TABLE wp_site(id INT PRIMARY KEY, domain TEXT, path TEXT) ENGINE=InnoDB' );
	$db->query( "INSERT INTO wp_site VALUES (1,'first.test','/')" );
	$db->query( 'CREATE TABLE wp_blogs(blog_id INT PRIMARY KEY,site_id INT,domain TEXT,path TEXT) ENGINE=InnoDB' );
	$db->query( "INSERT INTO wp_blogs VALUES (1,1,'first.test','/'),(2,1,'first.test','/sub/')" );
	foreach ( array( 'wp_options' => '', 'wp_2_options' => '/sub' ) as $table => $path ) {
		$db->query( "CREATE TABLE $table(option_name VARCHAR(64) PRIMARY KEY, option_value TEXT) ENGINE=InnoDB" );
		$db->query( "INSERT INTO $table VALUES ('home','https://first.test$path'),('siteurl','https://first.test$path'),('_transient_thing','cached')" );
	}
	$db->query( 'CREATE TABLE wp_custom(id INT AUTO_INCREMENT PRIMARY KEY, body TEXT, rawdata BLOB, flag INT) ENGINE=InnoDB' );
	$raw = "\0\xffhttps://first.test";
	$value = serialize( array( 'https://first.test/sub/صورة', 'https://first.test/submarine' ) );
	$db->prepare( 'INSERT INTO wp_custom VALUES (23,?,?,NULL)' )->execute( array( $value, $raw ) );
	$db->query( 'CREATE TABLE wp_bulk(id INT PRIMARY KEY, payload TEXT) ENGINE=InnoDB' );
	$bulk = $db->prepare( 'INSERT INTO wp_bulk VALUES (?, ?)' );
	for ( $i = 0; $i < 260; ++$i ) {
		$bulk->execute( array( $i, str_repeat( (string) $i, 1600 ) ) );
	}
	$sites = array( 1 => 'https://mirror.test', 2 => 'https://other.test' );
	blocked( fn() => ReplicaMap::destination( 'https://live.example' ), 'test_domain' );
	blocked( fn() => new ReplicaStore( $target, 'wp_', array( 1 => 'https://copy.test' ) ), 'site_count' );
	blocked( fn() => new ReplicaStore( $target, 'wp_', array( 1 => 'https://copy.test', 2 => 'http://copy.test/' ) ), 'duplicate_route' );
	$store = new ReplicaStore( $target, 'wp_', $sites );
	$store->lock();
	$tables = $store->scan( true );
	ensure( 2 === $tables['wp_options']['rows'] );
	$journal = new ReplicaJournal( $dir, 'approved', false );
	ensure( 3 === $store->copy( $tables, $journal, 3 ) );
	// Interrupted after CREATE LIKE and before the separate AUTO_INCREMENT adjustment.
	$journal->save( 3, 'wp_custom' );
	$db->query( "CREATE TABLE $target.wp_custom LIKE wp_custom" );
	$store->close();
	unset( $store );
	blocked( fn() => new ReplicaJournal( $dir, 'stale', true ), 'changed_plan' );
	$store = new ReplicaStore( $target, 'wp_', $sites );
	$store->lock();
	$journal = new ReplicaJournal( $dir, 'approved', true );
	ensure( count( $tables ) === $store->copy( $tables, $journal ) );
	$journal->save( count( $tables ) - 1, array_key_last( $tables ) );
	ensure( count( $tables ) === $store->copy( $tables, $journal ) );
	$json = file_get_contents( $dir . '/progress.json' );
	file_put_contents( $dir . '/progress.json', str_replace( 'approved', 'forged', $json ) );
	blocked( fn() => new ReplicaJournal( $dir, 'forged', true ), 'receipt' );
	ensure( $tables === $store->scan( false ) );
	$data = $db->query( "SELECT body,rawdata,flag FROM $target.wp_custom" )->fetch_row();
	ensure( array( serialize( array( 'https://other.test/صورة', 'https://mirror.test/submarine' ) ), $raw, null ) === $data );
	blocked( fn() => $store->copy( $tables ), 'occupied_database' );
	$store->assertUnchanged( $tables );
	$db->query( "UPDATE wp_bulk SET payload='updated' WHERE id=10" );
	blocked( fn() => $store->assertUnchanged( $tables ), 'source_drift' );
	$db->query( "UPDATE $target.wp_custom SET body='changed'" );
	ensure( $tables !== $store->scan( false ) );
	$db->query( "ALTER TABLE $target.wp_custom ADD COLUMN other INT" );
	blocked( fn() => $store->scan( false ), 'schema_mismatch' );
	echo "Replica map, data, scope, drift and occupied-target checks passed.\n";
} finally {
	if ( isset( $store ) ) {
		$store->close();
	}
	if ( is_file( $dir . '/progress.json' ) ) {
		unlink( $dir . '/progress.json' );
	}
	rmdir( $dir );
	$db->query( "DROP DATABASE $target" );
	$db->query( 'DROP DATABASE ' . DB_NAME );
}
