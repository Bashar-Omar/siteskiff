<?php
/** Disposable integration tests. Usage: php -d memory_limit=32M tests/engine.php [output.ssk] */
use SiteSkiff\{LocalFiles,Vault,Inventory,Engine};
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'FileFilter', 'Vault','Inventory','Frames','Engine' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function check( $value, $what ) {
	if ( ! $value ) {
		throw new RuntimeException( $what );
	}
}
function fails( $action, $expected ) {
	try {
		$action();
	} catch ( RuntimeException $e ) {
		check( $expected === $e->getMessage(), $e->getMessage() );
		return;
	}
	throw new RuntimeException( "Expected $expected" );
}
$base = sys_get_temp_dir() . '/ss-test-' . bin2hex( random_bytes( 10 ) );
$site = "$base/public";
mkdir( "$site/theme", 0700, true );
register_shutdown_function( static function () use ( $base ) {
	$all = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $all as $item ) {
		$item->isLink() || ! $item->isDir() ? unlink( $item->getPathname() ) : rmdir( $item->getPathname() );
	}
	rmdir( $base );
} );
$probe = "$base/probe";
check( ! LocalFiles::open( 'php://memory', 'rb' ), 'reject stream wrapper' );
check( ! LocalFiles::open( $probe, 'ab' ), 'reject unsupported mode' );
$stream = LocalFiles::open( $probe, 'xb' );
check( $stream && LocalFiles::write( $stream, "a\x00b" ), 'private stream' );
LocalFiles::close( $stream );
check( ! LocalFiles::open( $probe, 'xb' ), 'exclusive create' );
check( ! LocalFiles::publish( "$base/absent", $probe ), 'preserve original' );
check( symlink( $probe, "$base/alias" ), 'link fixture' );
check( ! LocalFiles::open( "$base/alias", 'wb' ) && ! LocalFiles::remove( "$base/alias" ), 'reject link mutation' );
check( ! LocalFiles::publish( $probe, "$base/alias" ) && "a\x00b" === file_get_contents( $probe ), 'preserve link target' );
unlink( "$base/alias" );
check( link( $probe, "$base/hard" ), 'hard link fixture' );
check( ! LocalFiles::open( "$base/hard", 'wb' ) && "a\x00b" === file_get_contents( $probe ), 'reject truncating hard links' );
unlink( "$base/hard" );
$write = LocalFiles::open( $probe, 'w+b' );
check( 0 === fstat( $write )['size'] && LocalFiles::write( $write, str_repeat( 'z', 1048600 ) ), 'large write' );
check( 1048600 === ftell( $write ), 'exact byte count' );
LocalFiles::close( $write );
check( ! LocalFiles::write( $write, 'x' ), 'closed descriptor' );
ob_start();
LocalFiles::output( static function ( $out ) use ( $probe ) {
	$in = Vault::open( $probe, 'rb' );
	fseek( $in, 1048598 );
	check( 2 === stream_copy_to_stream( $in, $out, 2 ), 'partial response' );
	LocalFiles::close( $in );
	Vault::write( $out, "\0<>&\xff" );
} );
check( "zz\0<>&\xff" === ob_get_clean(), 'exact binary response' );
check( ! LocalFiles::removeEmpty( $base ) && file_exists( $probe ), 'no recursive delete' );
check( LocalFiles::directory( "$base/empty" ) && LocalFiles::removeEmpty( "$base/empty" ), 'empty cleanup' );
check( LocalFiles::remove( $probe ), 'dispose probe' );

$key = str_repeat( 'a', 64 );
fails( fn() => ( new Vault( $site, $key, array( $site ) ) )->directory(), 'storage' );
$vault = new Vault( $base, $key, array( $site ) );
$dir = $vault->directory();
$engine = new Engine( $vault, new Inventory() );
$vault->locked( fn() => fails( fn() => $engine->command( 'status' ), 'busy' ) );
$items = array( 'themes/example' => array( 'path' => "$site/theme" ) );
for ( $i = 0; $i < 650; ++$i ) {
	file_put_contents( "$site/theme/file-$i", "value-$i" );
}
file_put_contents( "$site/theme/empty", '' );
file_put_contents( "$site/theme/.env", 'DO NOT EXPORT' );
file_put_contents( "$site/theme/صورة.txt", str_repeat( 'أ', 2000 ) );
symlink( "$site/theme/.env", "$site/theme/linked" );
$out = fopen( "$site/theme/movie.mp4", 'wb' );
for ( $i = 0; $i < 48; ++$i ) {
	fwrite( $out, str_repeat( chr( $i ), 1048576 ) );
}
fclose( $out );
$id = $engine->start( $items )['id'];
fails( fn() => $engine->start( $items ), 'existing' );
fails( fn() => $engine->command( 'discard', 'other' ), 'stale' );
fails( fn() => $engine->download( $id, fn() => false ), 'stale' );
$s = $engine->command( 'tick', $id );
check( 'scan' === $s['phase'] && 1 === $s['revision'], 'paged walk' );
foreach ( array( 'tick', 'pause', 'discard' ) as $command ) {
	fails( fn() => $engine->command( $command, $id, 0 ), 'stale' );
}
check( $engine->command( 'status' ) === $s, 'stale commands leave progress intact' );
file_put_contents( "$dir/inventory", "discard me\n", FILE_APPEND );
for ( $i = 0; $i < 100 && $s['bytes'] < 1000000; ++$i ) {
	$s = $engine->command( 'tick', $id );
}
check( $s['files'] === 653 && $s['skipped']['link'] === 1 && $s['skipped']['hidden_or_invalid'] === 1, 'inventory' );
check( $s['bytes'] > 0 && 'capture' === $s['phase'], 'partial snapshot' );
file_put_contents( "$dir/snapshot.ssk", 'orphan tail', FILE_APPEND );
$engine->command( 'pause', $id );
$engine = new Engine( $vault, new Inventory() );
check( $engine->command( 'tick', $id )['bytes'] === $s['bytes'], 'paused state' );
$engine->command( 'resume', $id );
for ( $i = 0; $i < 100 && 'ready' !== $s['phase']; ++$i ) {
	$s = $engine->command( 'tick', $id );
	check( ! $s['error'], $s['error'] );
}
check( 'ready' === $s['phase'] && $s['files'] === $s['done'] && $s['parts'] === 700, 'receipts' );
$engine->expire( -1 );
$engine->download( $id, static function ( $fp, $length ) use ( $argv ) {
	if ( isset( $argv[1] ) ) {
		check( $length === stream_copy_to_stream( $fp, fopen( $argv[1], 'xb' ) ), 'stream' );
	}
} );
$engine->command( 'discard', $id );
check( ! file_exists( "$dir/snapshot.ssk" ), 'discard' );
$one = array( 'plugins/example.php' => array( 'path' => "$site/theme/file-1" ) );
$id = $engine->start( $one )['id'];
$engine->command( 'tick', $id );
file_put_contents( "$site/theme/file-1", 'changed length' );
check( $engine->command( 'tick', $id )['error'] === 'source_changed', 'mutation' );
$engine->command( 'discard', $id );
$id = $engine->start( $one )['id'];
$engine->command( 'tick', $id );
$engine->command( 'tick', $id );
$stamp = filemtime( "$site/theme/file-1" );
file_put_contents( "$site/theme/file-1", 'CHANGED LENGTH' );
touch( "$site/theme/file-1", $stamp );
check( $engine->command( 'tick', $id )['error'] === 'source_changed', 'content changed with stable size and mtime' );
$engine->command( 'discard', $id );
$id = $engine->start( $one )['id'];
$engine->command( 'tick', $id );
$engine->command( 'tick', $id );
$fp = fopen( "$dir/snapshot.ssk", 'r+b' );
fseek( $fp, 44 );
fwrite( $fp, 'DEAD' );
fclose( $fp );
check( $engine->command( 'tick', $id )['error'] === 'corrupt', 'tamper' );
$engine->expire( -1 );
check( 'idle' === $engine->command( 'status' )['phase'], 'expiry' );
echo "PASS 653 files / 700 frames / 48 MiB single file. Peak " . memory_get_peak_usage( true ) . " bytes\n";

require dirname( __DIR__ ) . '/siteskiff/src/JobController.php';
use SiteSkiff\{FileFilter,JobController};
check( JobController::range( 'bytes=-9', 100 ) === array( 91, 99 ), 'suffix' );
check( JobController::range( 'bytes=101-', 100 ) === null, 'unsatisfiable' );
check( JobController::range( 'bytes=10-19', 100 ) === array( 10, 19 ), 'range' );
$f = FileFilter::parse( array( 'extensions' => 'txt, jpg', 'minimum' => '1', 'maximum' => '10', 'since' => '2020-01-01' ) );
check( FileFilter::matches( $f, 'A.JPG', array( 'size' => 1024, 'mtime' => 1700000000 ) ), 'filter' );
check( ! FileFilter::matches( $f, 'A.JPG', array( 'size' => 1024, 'mtime' => 1000 ) ), 'date' );
check( ! FileFilter::matches( $f, 'A.JPG', array( 'size' => 40, 'mtime' => 1700000000 ) ), 'size' );
$id = $engine->start( $items, array( 'extensions' => 'txt' ) )['id'];
for ( $i = 0; $i < 20; ++$i ) {
	$s = $engine->command( 'tick', $id );
	if ( 'ready' === $s['phase'] ) {
		break;
	}
}
check( 'ready' === $s['phase'] && 1 === $s['files'] && 652 === $s['skipped']['filtered'], 'filtered snapshot' );
echo "PASS filters, bounds and ranges\n";
