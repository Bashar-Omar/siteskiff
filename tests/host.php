<?php
use SiteSkiff\HostChecks;
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/siteskiff/src/HostChecks.php';
$checks = HostChecks::evaluate( array( 'storage' => true, 'zip' => true, 'mysqli' => true, 'export' => true, 'import' => true ) );
if ( ! $checks['portable']['passed'] || $checks['peer_pull']['passed'] || $checks['selective_cli']['passed']
	|| ! in_array( 'isolated', $checks['selective_cli']['missing'], true ) || $checks['drive']['passed'] ) {
	throw new LogicException( 'host checks' );
}
echo "Host requirements and isolated recovery guard passed\n";
