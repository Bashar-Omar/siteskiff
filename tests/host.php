<?php
use SiteSkiff\HostChecks;
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/siteskiff/src/HostChecks.php';
$checks = HostChecks::evaluate( array( 'storage' => true, 'zip' => true, 'mysqli' => true, 'export' => true, 'import' => true ) );
if ( ! $checks['portable']['passed'] || $checks['peer_pull']['passed'] || $checks['selective_cli']['passed']
	|| ! in_array( 'isolated', $checks['selective_cli']['missing'], true ) || $checks['drive']['passed'] ) {
	throw new LogicException( 'host checks' );
}
require dirname( __DIR__ ) . '/siteskiff/src/Import/Inbox.php';
foreach ( array( 8193 => 0, 24575 => 0, 24576 => 16384, 2000000 => 1048576 ) as $max => $expected ) {
	if ( SiteSkiff\Import\Inbox::upload_limit( $max ) !== $expected ) {
		throw new LogicException( 'upload size' );
	}
}
$native = HostChecks::evaluate( array_fill_keys( array( 'storage', 'zip', 'https', 'sodium', 'export', 'import' ), true ) );
if ( ! $native['encrypted_export']['passed'] || $native['drive']['passed'] ) {
	throw new LogicException( 'local encryption must be independent of a cloud account' );
}
echo "Host requirements and isolated recovery guard passed\n";
