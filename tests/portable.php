<?php
/** Generate two small, independent transport fixtures, with a frame crossing a part boundary. */
use SiteSkiff\{Frames,Vault};
use SiteSkiff\Portable\{Bundle,CoreInventory,Planner};
use SiteSkiff\Database\Stream;

define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Vault', 'Frames', 'Database/Stream', 'Portable/Bundle', 'Portable/CoreInventory', 'Portable/Planner' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}

function demand( bool $ok ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'Fixture assertion failed' );
	}
}

$root = sys_get_temp_dir() . '/ssk-pkg-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700 );
register_shutdown_function( static function () use ( $root ) {
	$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $entries as $entry ) {
		$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
	}
	rmdir( $root );
} );
foreach ( array( 'live', 'ref' ) as $tree ) {
	mkdir( "$root/$tree/wp-includes", 0700, true );
	mkdir( "$root/$tree/wp-admin" );
	file_put_contents( "$root/$tree/wp-includes/version.php", 'fixture' );
	file_put_contents( "$root/$tree/index.php", $tree );
}
touch( "$root/live/wp-config.php" );
touch( "$root/live/custom.php" );
touch( "$root/ref/wp-admin/missing.php" );
$core = CoreInventory::report( "$root/live", "$root/ref", 'fixture' );
demand( array( 'custom.php' ) === $core['extra'] && array( 'index.php' ) === $core['changed'] && array( 'wp-admin/missing.php' ) === $core['missing'] );
foreach ( array( array(), array( '../uploads' ), array( 'plugins', 'plugins' ), array( 'root' => 'uploads' ) ) as $scope ) {
	try {
		Planner::groups( $scope );
		throw new RuntimeException( 'Recipe accepted' );
	} catch ( InvalidArgumentException ) {
		// Expected.
	}
}

foreach ( array( 1, 2 ) as $revision ) {
	$fp = Vault::open( "$root/snapshot.ssk", 'wb' );
	Vault::write( $fp, Frames::MAGIC );
	for ( $i = 0; $i < 5; ++$i ) {
		Vault::write( $fp, Frames::file( 'uploads/test.mp4', 5 * Frames::BLOCK, $i * Frames::BLOCK, str_repeat( chr( $revision ), Frames::BLOCK ) ) );
	}
	Vault::write( $fp, Frames::file( "uploads/$revision.txt", 0, 0, '' ) );
	Vault::write( $fp, Frames::encode( array( 'end' => true, 'files' => 2, 'bytes' => 5 * Frames::BLOCK, 'parts' => 6, 'skipped' => array() ) ) );
	fclose( $fp );
	$fp = Vault::open( "$root/portable.ssdb", 'wb' );
	$writer = new Stream( $fp, array( 'prefix' => 'wp_', 'tables' => array( 'wp_posts' ), 'consistency' => 'innodb-snapshot', 'timezone' => 'UTC' ) );
	$writer->table( 'wp_posts', array(
		'columns' => array( array( 'name' => 'id', 'sql_type' => 'int', 'nullable' => false ) ),
		'primary' => array( 'id' ), 'method' => 'keyset', 'ddl_base64' => base64_encode( 'fixture' ),
	) );
	for ( $i = 0; $i < $revision; ++$i ) {
		$writer->row( array( (string) $i ) );
	}
	$receipt = $writer->complete();
	fclose( $fp );
	clearstatcache();
	$manifest = array(
		'format' => 'siteskiff/1-alpha', 'consistency' => 'best-effort', 'snapshot' => bin2hex( random_bytes( 16 ) ),
		'scope' => array( 'wordpress' => 'fixture', 'home' => 'https://old.example', 'siteurl' => 'https://old.example/cms', 'include' => array( 'uploads' ), 'tables' => array( 'wp_posts' ) ), 'core' => $core,
	);
	foreach ( Bundle::STREAMS as $stream => $file ) {
		$manifest['streams'][ $stream ] = array( 'bytes' => filesize( "$root/$file" ), 'sha256' => hash_file( 'sha256', "$root/$file" ) );
	}
	$manifest['streams']['database'] += array( 'rows' => $receipt['rows'], 'records_sha256' => $receipt['sha256'] );
	$manifest['streams']['files'] += array( 'count' => 2, 'skipped' => array() );
	$builder = new Bundle();
	$bad = $manifest;
	$bad['streams']['database']['sha256'] = str_repeat( '0', 64 );
	try {
		$builder->publish( $root, $bad );
		throw new LogicException( 'Wrong digest accepted' );
	} catch ( RuntimeException $error ) {
		demand( 'package_error' === $error->getMessage() && ! file_exists( "$root/site.ssk.zip" ) );
	}
	$length = $builder->publish( $root, $manifest );
	$target = fopen( "fixture-$revision.ssk.zip", 'xb' );
	demand( stream_copy_to_stream( fopen( "$root/site.ssk.zip", 'rb' ), $target ) === $length );
	fclose( $target );
	Vault::clean( $root );
}
echo "PASS recipe, core inventory, digest refusal and package publication\n";
