<?php
/** MariaDB integration. Use only the local disposable ssk_test database. */
use SiteSkiff\Restore\Tables;
use SiteSkiff\Database\Capture;

define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Vault', 'Frames', 'Database/Stream', 'Database/Capture', 'Import/Rewrite', 'Import/Streams', 'Restore/Tables' ) as $file ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$file.php";
}
function check_state( bool $ok ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'Recovery invariant failed' );
	}
}
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = new mysqli( '127.0.0.1', 'root', getenv( 'SSK_TEST_PASSWORD' ) ?: '', 'ssk_test', (int) ( getenv( 'SSK_TEST_PORT' ) ?: 3306 ) );
$token = bin2hex( random_bytes( 8 ) );
$dir = sys_get_temp_dir() . '/ssk-restore-' . $token;
mkdir( $dir, 0700 );
$from = 'src_' . $token . '_';
$to = 'dst_' . $token . '_';
$t = new Tables( $db, $to, $token );
$created = array();
try {
	foreach ( array( $from, $to ) as $prefix ) {
		foreach ( Tables::GROUP as $key ) {
			$name = $prefix . $key;
			$fields = 'posts' === $key ? ', post_author INT, post_type VARCHAR(30), post_content TEXT' : '';
			$db->query( "CREATE TABLE $name (ID INT PRIMARY KEY $fields) ENGINE=InnoDB" );
			$created[] = $name;
		}
	}
	foreach ( array( $from, $to ) as $prefix ) {
		$db->query( "CREATE TABLE {$prefix}links (link_id INT PRIMARY KEY, link_owner INT, link_url TEXT) ENGINE=InnoDB" );
		$created[] = $prefix . 'links';
	}
	$db->query( "INSERT INTO {$from}links VALUES (1,1,'https://old.example/guide')" );
	$db->query( "INSERT INTO {$to}links VALUES (2,1,'original')" );
	$db->query( "CREATE TABLE {$to}users (ID INT PRIMARY KEY)" );
	$created[] = $to . 'users';
	$db->query( "INSERT INTO {$to}users VALUES (1)" );
	$db->query( "INSERT INTO {$from}posts VALUES (1,1,'post','https://old.example/story')" );
	$db->query( "INSERT INTO {$to}posts VALUES (2,1,'post','original')" );
	$tables = array_map( static fn( $key ) => $from . $key, Tables::GROUP );
	$tables[] = $from . 'links';
	$fp = fopen( $dir . '/database.bin', 'xb' );
	$receipt = ( new Capture( $db, $from ) )->export( $tables, $fp );
	fclose( $fp );
	$state = array(
		'prefix' => $from, 'target' => array( 'home' => 'https://new.example', 'siteurl' => 'https://new.example', 'prefix' => $to ),
		'manifest' => array(
			'scope' => array( 'home' => 'https://old.example', 'siteurl' => 'https://old.example', 'tables' => $tables ),
			'streams' => array( 'database' => array( 'rows' => $receipt['rows'], 'records_sha256' => $receipt['sha256'] ) ),
		),
	);
	$partial = $state;
	array_shift( $partial['manifest']['scope']['tables'] );
	try {
		$t->prepare( $dir, $partial );
		throw new LogicException( 'Incomplete table set accepted' );
	} catch ( RuntimeException $error ) {
		check_state( 'dependencies' === $error->getMessage() );
	}
	$plan = $t->prepare( $dir, $state );
	check_state( ! $t->switched() && $plan['before'] === $t->fingerprint( 'live' ) && $plan['before'] === $t->fingerprint( 'copy' ) );
	$t->swap( true );
	check_state( $t->switched() && $plan['after'] === $t->fingerprint( 'live' ) );
	check_state( 'https://new.example/story' === $db->query( "SELECT post_content FROM {$to}posts" )->fetch_row()[0] );
	$t->swap( false );
	check_state( ! $t->switched() && $plan['before'] === $t->fingerprint( 'live' ) );
	check_state( 'original' === $db->query( "SELECT link_url FROM {$to}links" )->fetch_row()[0] );
	$t->cleanup( false );
	$t = new Tables( $db, $to, $token, true );
	$extended = $t->prepare( $dir, $state );
	check_state( 9 === count( $extended['after'] ) );
	$t->swap( true );
	check_state( 'https://new.example/guide' === $db->query( "SELECT link_url FROM {$to}links" )->fetch_row()[0] );
	$t->swap( false );
	check_state( 'original' === $db->query( "SELECT link_url FROM {$to}links" )->fetch_row()[0] );
	echo "PASS selective content dependencies, private shadows, switch and rollback\n";
} finally {
	$t->cleanup( false );
	$t->cleanup( true );
	foreach ( $created as $table ) {
		$db->query( "DROP TABLE $table" );
	}
	@unlink( $dir . '/database.bin' );
	rmdir( $dir );
}
