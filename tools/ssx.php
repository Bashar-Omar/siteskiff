<?php
use SiteSkiff\Crypto\Envelope;
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
require dirname( __DIR__ ) . '/siteskiff/src/Crypto/Envelope.php';
umask( 0077 );
$tmp = null;
try {
	if ( ! extension_loaded( 'sodium' ) ) {
		throw new RuntimeException();
	}
	$op = $argv[1] ?? '';
	if ( 'keygen' === $op && 3 === $argc ) {
		$key = Envelope::generate();
		$out = @fopen( $argv[2], 'xb' );
		if ( ! $out || fwrite( $out, $key . "\n" ) !== strlen( $key ) + 1 || ! fflush( $out ) ) {
			throw new RuntimeException();
		}
		fclose( $out );
		echo Envelope::recipient( $key ) . "\n";
	} elseif ( 'public' === $op && 3 === $argc ) {
		echo Envelope::recipient( file_get_contents( $argv[2], false, null, 0, 256 ) ) . "\n";
	} elseif ( in_array( $op, array( 'seal', 'open' ), true ) && 5 === $argc ) {
		$in = fopen( $argv[3], 'rb' );
		$key = file_get_contents( $argv[2], false, null, 0, 256 );
		$path = $argv[4] . '.' . bin2hex( random_bytes( 12 ) ) . '.partial';
		$out = fopen( $path, 'xb' );
		if ( ! $out ) {
			throw new RuntimeException();
		}
		$tmp = $path;
		if ( 'open' === $op ) {
			Envelope::unseal( $in, $out, $key );
		} else {
			Envelope::seal( $in, $out, $key );
		}
		if ( ! fflush( $out ) || ! fclose( $out ) || ! @link( $tmp, $argv[4] ) ) {
			throw new RuntimeException();
		}
		unlink( $tmp );
	} else {
		fwrite( STDERR, "php tools/ssx.php keygen PRIVATE | public PRIVATE | seal PUBLIC INPUT OUTPUT | open PRIVATE INPUT OUTPUT\n" );
		exit( 2 );
	}
} catch ( Throwable ) {
	if ( is_resource( $out ?? null ) ) {
		fclose( $out );
	}
	if ( $tmp && is_file( $tmp ) ) {
		unlink( $tmp );
	}
	fwrite( STDERR, "Failed. Check sodium, key, file integrity and a fresh output path on a filesystem supporting hard links.\n" );
	exit( 1 );
}
