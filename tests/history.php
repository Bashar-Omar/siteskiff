<?php
use SiteSkiff\{Frames,Vault};
use SiteSkiff\History\Chain;

define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Vault', 'Frames', 'Import/Streams', 'History/Chain' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function ensure( bool $ok ): void {
	if ( ! $ok ) {
		throw new LogicException( 'History assertion failed' );
	}
}
function blocked( callable $fn, string $code ): void {
	try {
		$fn();
		throw new LogicException( 'Invalid operation accepted' );
	} catch ( RuntimeException $e ) {
		ensure( $e->getMessage() === $code );
	}
}
$vault = new Vault( sys_get_temp_dir(), bin2hex( random_bytes( 32 ) ), array() );
$dir = $vault->directory();
register_shutdown_function( static function () use ( $dir ) {
	array_map( 'unlink', glob( "$dir/*" ) );
	rmdir( $dir );
} );
$chain = new Chain( $vault );
$head = '';
$unchanged = random_bytes( 8192 );
foreach ( array(
	array( 'a' => $unchanged, 'b' => 'v1', 'c' => 'gone' ),
	array( 'b' => 'v2', 'a' => $unchanged ),
	array( 'empty' => '', 'a' => $unchanged, 'b' => 'v2' ),
) as $revision => $files ) {
	$data = Frames::MAGIC;
	$total = 0;
	foreach ( $files as $path => $raw ) {
		$total += strlen( $raw );
		$data .= Frames::file( "uploads/$path", strlen( $raw ), 0, $raw );
	}
	$data .= Frames::encode( array( 'end' => true, 'files' => count( $files ), 'bytes' => $total, 'parts' => count( $files ), 'skipped' => array() ) );
	$fp = tmpfile();
	fwrite( $fp, $data );
	$p = $chain->add( $fp, $head );
	blocked( fn() => $chain->add( $fp, $head ), 'stale' );
	$ids[] = $head = $p['id'];
	ensure( ! $revision || $p['stored'] < $p['size'] );
	$chain->recover( $head, static fn( $out ) => ensure( stream_get_contents( $out ) === $data ) );
	fclose( $fp );
}
blocked( fn() => $chain->prune( $ids[0] ), 'referenced' );
blocked( fn() => $chain->prune( $ids[1] ), 'referenced' );
ensure( $chain->recover( $head )['ok'] );
file_put_contents( "$dir/$ids[0].blocks", 'bad', FILE_APPEND );
blocked( fn() => $chain->recover( $head ), 'integrity' );
ensure( ! $chain->status()['drill']['ok'] && ! file_exists( "$dir/recovery.tmp" ) );
foreach ( array_reverse( $ids ) as $id ) {
	$chain->prune( $id );
}
ensure( ! $chain->status()['points'] );
echo "PASS ordered deltas, deletes, stale writer, dependency locks, corruption and drill\n";
