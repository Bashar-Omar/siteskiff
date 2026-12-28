<?php
/** Run with wp --skip-plugins --skip-themes eval-file tools/recover.php status. */
if ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once dirname( __DIR__ ) . '/siteskiff/siteskiff.php';
$action = $args[0] ?? 'status';
if ( ! in_array( $action, array( 'status', 'rollback' ), true ) ) {
	WP_CLI::error( 'Only status and rollback are available here.' );
}
$options = array();
if ( 'rollback' === $action ) {
	if ( count( $args ) !== 4 || 'offline' !== $args[3] ) {
		WP_CLI::error( 'Pass rollback, the plan digest, destination host and offline acknowledgement.' );
	}
	$options = array( 'plan' => $args[1], 'confirm' => $args[2], 'offline' => true );
}
$jobs = new SiteSkiff\JobController( new SiteSkiff\Catalog() );
$command = new SiteSkiff\Restore\Command( $jobs, new SiteSkiff\Database\Controller( $jobs ) );
$command( array( $action ), $options );
