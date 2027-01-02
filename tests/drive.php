<?php
use SiteSkiff\Vault;
use SiteSkiff\Crypto\Envelope;
use SiteSkiff\Import\{Inbox,Inspector};
use SiteSkiff\Drive\{Api,Delivery,Queue,Store};
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Frames', 'Vault', 'Portable/Bundle', 'Import/Rewrite', 'Import/Streams', 'Import/Inspector', 'Import/Inbox', 'Crypto/Envelope', 'Crypto/Unlock', 'Drive/Api', 'Drive/Delivery', 'Drive/Queue', 'Drive/Store' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function ensure( bool $ok ): void {
	if ( ! $ok ) {
		throw new LogicException( 'Drive invariant failed' );
	}
}
function refuses( callable $fn, string $error ): void {
	try {
		$fn();
		throw new LogicException( 'Expected rejection' );
	} catch ( RuntimeException $e ) {
		ensure( $error === $e->getMessage() );
	}
}
$root = sys_get_temp_dir() . '/ssk-drive-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700 );
register_shutdown_function( static function () use ( $root ) {
	foreach ( glob( "$root/*" ) as $dir ) {
		array_map( 'unlink', glob( "$dir/*" ) );
		rmdir( $dir );
	}
	rmdir( $root );
} );
$vault = new Vault( $root, hash( 'sha256', 'drive' ), array() );
$in = new Vault( $root, hash( 'sha256', 'unseal' ), array() );
$inbox = new Inbox( $in, new Inspector() );
$key = Envelope::generate();
$public = Envelope::recipient( $key );
$store = new Store( $vault, random_bytes( 32 ) );
$bytes = '';
$count = 0;
$quota = 1;
$refresh = false;
$probe = false;
$remote = array();
$http = static function ( $method, $url, $headers, $body ) use ( &$bytes, &$count, &$quota, &$refresh, &$probe, &$remote ) {
	$json = static fn( $data ) => array( 'code' => 200, 'body' => json_encode( $data ) );
	if ( 'https://oauth2.googleapis.com/token' === $url ) {
		$refresh = str_contains( $body, 'grant_type=refresh_token' );
		return $json( array( 'access_token' => 'temporary', 'refresh_token' => 'dummy-refresh', 'expires_in' => 3600 ) );
	}
	if ( 'https://oauth2.googleapis.com/revoke' === $url ) {
		return $json( array() );
	}
	ensure( 'Bearer temporary' === $headers['Authorization'] );
	if ( str_contains( $url, '/about?' ) ) {
		return $json( array( 'user' => array( 'permissionId' => 'user' ), 'storageQuota' => array( 'limit' => $quota ) ) );
	}
	if ( str_contains( $url, '/generateIds?' ) ) {
		return $json( array( 'ids' => array( 'fixed' . ++$count ) ) );
	}
	if ( 'POST' === $method ) {
		$meta = json_decode( $body, true );
		if ( isset( $meta['mimeType'] ) ) {
			return $json( $meta );
		}
		$remote = $meta + array( 'size' => $headers['X-Upload-Content-Length'] );
		return array( 'location' => Api::UPLOAD . '?upload_id=fake', 'code' => 200, 'body' => '' );
	}
	if ( 'PUT' === $method ) {
		if ( ! $bytes ) {
			$bytes = substr( $body, 0, 262144 );
			throw new RuntimeException( 'retry' );
		}
		if ( ! $body ) {
			ensure( str_starts_with( $headers['Content-Range'], 'bytes */' ) );
			$probe = true;
		} else {
			ensure( str_starts_with( $headers['Content-Range'], 'bytes ' . strlen( $bytes ) . '-' ) );
			$bytes .= $body;
		}
		if ( strlen( $bytes ) === (int) $remote['size'] ) {
			$remote['sha256Checksum'] = hash( 'sha256', $bytes );
			return $json( $remote );
		}
		return array( 'code' => 308, 'range' => 'bytes=0-' . ( strlen( $bytes ) - 1 ), 'body' => '' );
	}
	if ( str_contains( $url, 'alt=media' ) ) {
		$range = substr( $headers['Range'], 6 );
		[ $start, $end ] = explode( '-', $range );
		return array( 'code' => 206, 'body' => substr( $bytes, $start, $end - $start + 1 ), 'content_range' => 'bytes ' . $range . '/' . strlen( $bytes ) );
	}
	return $json( $remote );
};
$api = new Api( 'client', 'fake', 'https://demo.example/callback', $http );
$delivery = new Delivery( $api );
$queue = new Queue( $delivery );
refuses( fn() => Api::session( 'https://unrelated.example/upload' ), 'drive' );
$store->locked( static function ( &$s, $dir, $save ) use ( $api, $public, $queue ) {
	parse_str( parse_url( $api->authorize( $s, 'operator' ), PHP_URL_QUERY ), $params );
	refuses( fn() => $api->exchange( $s, 'other', $params['state'], 'code', $save ), 'reconnect' );
	$api->exchange( $s, 'operator', $params['state'], 'code', $save );
	refuses( fn() => $api->exchange( $s, 'operator', $params['state'], 'code', $save ), 'reconnect' );
	$s['credentials']['expires'] = 0;
	$fp = fopen( 'fixture-1.ssk.zip', 'rb' );
	Queue::add( $s, $dir, $fp, 'portable', $public, $save );
	fclose( $fp );
} );
$step = static function () use ( $queue, $store ) {
	return $store->locked( static function ( &$s, $dir, $save ) use ( $queue ) {
		$s['after'] = 0;
		$queue->work( $s, $dir, $save );
		return Queue::status( $s );
	} );
};
refuses( $step, 'quota' );
ensure( $refresh );
$quota = 50000000;
$step();
refuses( $step, 'retry' );
$status = $step();
ensure( $probe && 262144 === $status['queue'][0]['offset'] && ! str_contains( json_encode( $status ), 'upload_id' ) );
for ( $i = 0; $i < 5 && $status['queue']; ++$i ) {
	$status = $step();
}
ensure( ! $status['queue'] && $status['history'][0]['verified'] > 0 && 5 === $count );
ensure( ! str_contains( file_get_contents( $vault->directory() . '/state.json' ), 'dummy-refresh' ) );
$target = array( 'home' => 'https://new.example', 'siteurl' => 'https://new.example/app', 'prefix' => 'new_', 'wordpress' => 'fixture' );
$store->locked( static function ( &$s ) use ( $delivery, $inbox, $target, $api ) {
	for ( $n = 0; $n < 10; ++$n ) {
		$box = $delivery->receive( $s, reset( $s['history'] ), $inbox, $target );
		if ( 'encrypted' === $box['phase'] ) {
			break;
		}
	}
	ensure( 'encrypted' === $box['phase'] );
	$api->revoke( $s );
} );
$box = $inbox->run( 'status', array(), $target );
$attempt = fn( $k ) => $inbox->run( 'unlock', $box + array( 'key' => $k ), $target );
refuses( fn() => $attempt( Envelope::generate() ), 'envelope' );
$path = $in->directory() . '/incoming.bin';
foreach ( array( substr( $bytes, 0, -1 ), $bytes . 'x', substr_replace( $bytes, chr( ord( $bytes[160] ) ^ 1 ), 160, 1 ) ) as $bad ) {
	file_put_contents( $path, $bad );
	refuses( fn() => $attempt( $key ), 'envelope' );
	ensure( ! file_exists( $in->directory() . '/unlocked.bin' ) );
}
file_put_contents( $path, $bytes );
ensure( 'inspected' === $attempt( $key . "\n" . $public )['phase'] );
echo "SSX1, OAuth state, refresh, quota, lost acknowledgement, Drive ranges, receipt, quarantine and unlock passed.\n";

refuses( fn() => $api->authorize( $remote, '' ), 'reconnect' );
foreach ( array( array( 'scope' => 'unrequested' ), array( 'token_type' => 'Other' ), array( 'access_token' => "invalid\nheader" ) ) as $bad ) {
	$reply = $bad + array( 'access_token' => 'test', 'refresh_token' => 'fake' );
	$client = new Api( 'id', 'secret', 'https://example.test', fn() => array( 'code' => 200, 'body' => json_encode( $reply ) ) );
	$test = array();
	parse_str( parse_url( $client->authorize( $test, 'session' ), PHP_URL_QUERY ), $query );
	refuses( fn() => $client->exchange( $test, 'session', $query['state'], 'code', static fn() => null ), 'reconnect' );
}
$state = array(
	'pending' => array(), 'credentials' => array(), 'public' => 'demo', 'auto' => true, 'failures' => 3, 'after' => time() + 60,
	'queue' => array( array( 'id' => 'saved', 'uri' => 'private', 'probe' => true, 'offset' => 123 ) ),
);
Queue::disconnect( $state );
ensure( ! array_intersect( array( 'credentials', 'public', 'pending' ), array_keys( $state ) ) && ! $state['auto'] && ! $state['after'] );
ensure( array( array( 'id' => 'saved', 'offset' => 0 ) ) === $state['queue'] );
echo "OAuth response policy and queued disconnect passed\n";

require_once dirname( __DIR__ ) . '/siteskiff/src/Drive/WebClient.php';
$callback = 'https://example.test/wp-admin/admin-post.php?action=siteskiff_drive_callback';
$web = array(
	'client_id' => 'example-123.apps.googleusercontent.com', 'client_secret' => 'fixture-test-secret',
	'redirect_uris' => array( $callback ), 'token_uri' => 'https://ignored.example',
);
$parse = static fn( $data ) => SiteSkiff\Drive\WebClient::parse( json_encode( $data ), $callback );
$parsed = $parse( array( 'web' => $web ) );
ensure( array( 'id' => $web['client_id'], 'secret' => $web['client_secret'] ) === $parsed );
refuses( fn() => $parse( array( 'installed' => $web ) ), 'client' );
refuses( fn() => $parse( array( 'web' => array( 'redirect_uris' => array( $callback . '/' ) ) + $web ) ), 'callback' );
refuses( fn() => $parse( array( 'web' => array( 'client_id' => 'wrong' ) + $web ) ), 'client' );
refuses( fn() => $parse( array( 'web' => $web, 'filler' => str_repeat( 'x', 16384 ) ) ), 'client' );
ensure( ! str_contains( json_encode( Queue::status( array( 'web' => $parsed, 'site' => 'test', 'queue' => array(), 'history' => array(), 'auto' => false, 'error' => '' ) ) ), 'fixture-test-secret' ) );
echo "Client file validation, callback binding and redaction passed\n";
