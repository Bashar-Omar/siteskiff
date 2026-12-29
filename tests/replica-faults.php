<?php
/** Fixture-only WP-CLI bootstrap. Load explicitly with --require on a disposable local installation. */
namespace SiteSkiff\Lab;

if ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== getenv( 'WP_ENVIRONMENT_TYPE' ) ) {
	exit( 1 );
}

function disk_free_space( $dir ) {
	return 'limited' === getenv( 'SSK_FIXTURE_FAULT' ) ? 4096 : \disk_free_space( $dir );
}

function stream_copy_to_stream( $in, $out ) {
	if ( 'short' === getenv( 'SSK_FIXTURE_FAULT' ) && fstat( $in )['size'] > 1 ) {
		return \stream_copy_to_stream( $in, $out, 1 );
	}
	return \stream_copy_to_stream( $in, $out );
}

function rename( $from, $to ) {
	$fault = getenv( 'SSK_FIXTURE_FAULT' );
	if ( str_ends_with( $to, '/ready' ) && 'promotion' === $fault ) {
		exit( 73 );
	}
	if ( str_ends_with( $to, '/progress.json' ) && 'pause' === $fault && ! file_exists( $to ) ) {
		// Let a second process exercise the real database lock.
		$result = \rename( $from, $to );
		sleep( 4 );
		return $result;
	}
	return \rename( $from, $to );
}
