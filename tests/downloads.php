<?php
// The endpoints exit. Run each case in a separate process and verify the captured bytes at shutdown.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| 'ssk25dir' !== DB_NAME || ! current_user_can( 'install_plugins' ) || defined( 'SITESKIFF_STORAGE_DIR' ) ) {
	throw new RuntimeException( 'disposable_environment_required' );
}
$case = $args[0] ?? '';
if ( ! in_array( $case, array( 'key', 'range', 'head', 'full' ), true ) ) {
	throw new RuntimeException( 'test case required' );
}
$root = sys_get_temp_dir() . '/ssk-http-' . bin2hex( random_bytes( 12 ) );
if ( ! mkdir( $root, 0700 ) ) {
	throw new RuntimeException( 'temp' );
}
define( 'SITESKIFF_STORAGE_DIR', $root );
$jobs = new SiteSkiff\JobController( new SiteSkiff\Catalog() );
$dir = $jobs->vault()->directory();
$bytes = str_repeat( "A\0\xff&<", 70000 );
$id = bin2hex( random_bytes( 16 ) );
file_put_contents( $dir . '/snapshot.ssk', $bytes );
SiteSkiff\Vault::checkpoint( $dir, array( 'version' => 1, 'phase' => 'ready', 'id' => $id, 'written' => strlen( $bytes ) ) );
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_METHOD'] = 'key' === $case ? 'POST' : ( 'head' === $case ? 'HEAD' : 'GET' );
$_POST = array( 'mode' => 'key' );
$_GET = array( 'job' => $id );
$_REQUEST['_wpnonce'] = wp_create_nonce( 'key' === $case ? 'siteskiff_seal' : 'siteskiff_download_' . $id );
if ( 'range' === $case ) {
	$_SERVER['HTTP_RANGE'] = 'bytes=100-330000';
}
$actual = '';
ob_start( static function ( $buffer ) use ( &$actual ) {
	$actual .= $buffer;
	return '';
} );
$level = ob_get_level();
register_shutdown_function( static function () use ( $case, $dir, $root, $bytes, $level, &$actual ) {
	if ( ob_get_level() === $level ) {
		ob_end_flush();
	}
	SiteSkiff\Vault::clean( $dir );
	if ( is_file( $dir . '/lock' ) ) {
		unlink( $dir . '/lock' );
	}
	rmdir( $dir );
	rmdir( $root );
	if ( 'key' === $case ) {
		$lines = explode( "\n", $actual );
		$pass = count( $lines ) === 3 && '' === $lines[2] && SiteSkiff\Crypto\Envelope::recipient( $lines[0] ) === $lines[1];
	} else {
		$pass = $actual === match ( $case ) {
			'head' => '',
			'range' => substr( $bytes, 100, 329901 ),
			'full' => $bytes,
		};
	}
	if ( ! $pass || (int) http_response_code() >= 400 ) {
		fwrite( STDERR, "Failed response check ($case)\n" );
		exit( 1 );
	}
	fwrite( STDERR, "PASS exact response ($case)\n" );
} );
if ( 'key' === $case ) {
	( new SiteSkiff\Crypto\Download( $jobs ) )->send();
}
$jobs->stream();
