<?php
/** Run only from peer-transport.py with an ephemeral loopback listener. */
namespace SiteSkiff\Peer;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) || 4 !== $argc ) {
	exit( 2 );
}

// Assert the production pin before mapping only the test port. TLS verification stays on.
function curl_setopt_array( $handle, array $options ): bool {
	if ( array( 'peer.test:443:127.0.0.1' ) !== $options[CURLOPT_RESOLVE] ||
		true !== $options[CURLOPT_SSL_VERIFYPEER] || 2 !== $options[CURLOPT_SSL_VERIFYHOST] ||
		false !== $options[CURLOPT_FOLLOWLOCATION] || '' !== $options[CURLOPT_PROXY] ) {
		throw new \LogicException( 'unexpected connection policy' );
	}
	$port = (int) $GLOBALS['argv'][3];
	$options[CURLOPT_RESOLVE] = array( "peer.test:$port:127.0.0.1" );
	$options[CURLOPT_PORT] = $port;
	return \curl_setopt_array( $handle, $options );
}

define( 'ABSPATH', $argv[2] . '/' );
define( 'WPINC', 'fixture' );
require $argv[1] . '/wp-includes/Requests/src/Autoload.php';
\WpOrg\Requests\Autoload::register();
require dirname( __DIR__ ) . '/siteskiff/src/Peer/Endpoint.php';

$endpoint = new Endpoint();
$send = new \ReflectionMethod( $endpoint, 'send' );
$run = static fn( $data ) => $send->invoke( $endpoint, 'https://peer.test/wp-admin/admin-ajax.php', 'peer.test', '127.0.0.1', $data );
$batch = array( array( 'part' => 0 ), array( 'part' => 1 ), array( 'part' => 2 ) );
if ( $run( $batch ) !== $batch ) {
	throw new \LogicException( 'response order' );
}
foreach ( array( array( 4, 200, 'blocked' ), array( 5, 200, 'blocked' ), array( 3, 302, 'blocked' ),
	array( 3, 429, 'retry' ), array( 2, 403, 'blocked' ) ) as [ $part, $status, $expected ] ) {
	try {
		$run( array( compact( 'part', 'status' ) ) );
		throw new \LogicException( 'expected refusal' );
	} catch ( \RuntimeException $error ) {
		if ( $error->getMessage() !== $expected ) {
			throw $error;
		}
	}
}
echo "PASS TLS pin policy, ordered batch, body cap, encoding, redirect, retry and denial\n";
