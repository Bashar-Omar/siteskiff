<?php
/** Two disposable sibling schemas on the local CI database only. */
use SiteSkiff\Lab\{ReplicaMap, ReplicaStore, ReplicaFiles};
define( 'ABSPATH', __DIR__ );
define( 'DB_NAME', 'ssk_replica_' . bin2hex( random_bytes( 6 ) ) );
define( 'DB_HOST', '127.0.0.1:' . ( getenv( 'SSK_TEST_PORT' ) ?: '3306' ) );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', getenv( 'SSK_TEST_PASSWORD' ) ?: '' );
foreach ( array( 'Import/Rewrite', 'Lab/PrivateFile', 'Lab/ReplicaMap', 'Lab/ReplicaFiles', 'Lab/ReplicaStore' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function get_main_site_id() { return 1; }
function get_current_network_id() { return 1; }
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
	$sites = array( 1 => 'https://mirror.test', 2 => 'https://other.test' );
	blocked( fn() => ReplicaMap::destination( 'https://live.example' ), 'test_domain' );
	blocked( fn() => new ReplicaStore( $target, 'wp_', array( 1 => 'https://copy.test' ) ), 'site_count' );
	blocked( fn() => new ReplicaStore( $target, 'wp_', array( 1 => 'https://copy.test', 2 => 'http://copy.test/' ) ), 'duplicate_route' );
	$store = new ReplicaStore( $target, 'wp_', $sites );
	$store->lock();
	$tables = $store->scan( true );
	ensure( 2 === $tables['wp_options']['rows'] );
	$store->copy( $tables );
	ensure( $tables === $store->scan( false ) );
	$data = $db->query( "SELECT body,rawdata,flag FROM $target.wp_custom" )->fetch_row();
	ensure( array( serialize( array( 'https://other.test/صورة', 'https://mirror.test/submarine' ) ), $raw, null ) === $data );
	blocked( fn() => $store->copy( $tables ), 'occupied_database' );
	$db->query( "UPDATE $target.wp_custom SET body='changed'" );
	ensure( $tables !== $store->scan( false ) );
	$db->query( "ALTER TABLE $target.wp_custom ADD COLUMN other INT" );
	blocked( fn() => $store->scan( false ), 'schema_mismatch' );
	unset( $store );
	echo "Replica map, data, scope, drift and occupied-target checks passed.\n";
} finally {
	$db->query( "DROP DATABASE $target" );
	$db->query( 'DROP DATABASE ' . DB_NAME );
}
