<?php
use SiteSkiff\Vault;
use SiteSkiff\Import\{Inbox,Inspector};
use SiteSkiff\Peer\{Endpoint,Source,Receiver};
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/tools/offline.php';
foreach ( array( 'Frames', 'Vault', 'Portable/Bundle', 'Import/Rewrite', 'Import/Streams', 'Import/Inspector', 'Import/Inbox', 'Peer/Endpoint', 'Peer/Session', 'Peer/Audit', 'Peer/Source', 'Peer/Receiver' ) as $unit ) {
	require dirname( __DIR__ ) . "/siteskiff/src/$unit.php";
}
function verify( bool $ok ): void {
	if ( ! $ok ) {
		throw new LogicException( 'Transfer invariant failed' );
	}
}
function denied( callable $fn, string $code = 'denied' ): void {
	try {
		$fn();
		throw new LogicException( 'Unexpected acceptance' );
	} catch ( RuntimeException $e ) {
		verify( $code === $e->getMessage() );
	}
}
$wire_request = static fn( $body ) => SiteSkiff\Peer\Session::request( $body );
$base_fields = array( 'action' => 'siteskiff_peer', 'session' => str_repeat( 'a', 64 ), 'to' => 'https://peer.test' );
foreach ( array( 'poll', 'cancel', 'claim', 'read', 'finish' ) as $verb ) {
	$fields = match ( $verb ) {
		'claim' => array( 'invite' => str_repeat( 'b', 64 ) ),
		'finish' => array( 'digest' => str_repeat( 'c', 64 ) ),
		'read' => array( 'part' => '65535' ),
		default => array(),
	};
	$body = $base_fields + array( 'verb' => $verb ) + $fields;
	verify( $verb === $wire_request( $body )['verb'] );
	denied( fn() => $wire_request( $body + array( 'owner' => '1' ) ) );
	denied( fn() => $wire_request( array( 'session' => array() ) + $body ) );
}
foreach ( array( '00', '65536', '-1', '1.5', array(), ' 1' ) as $part ) {
	denied( fn() => $wire_request( $base_fields + array( 'verb' => 'read', 'part' => $part ) ) );
}
$root = sys_get_temp_dir() . '/ssk-peer-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700 );
register_shutdown_function( static function () use ( $root ) {
	foreach ( glob( "$root/*" ) as $dir ) {
		array_map( 'unlink', glob( "$dir/*" ) );
		rmdir( $dir );
	}
	rmdir( $root );
} );
foreach ( array( 'http://old.example', 'https://user@old.example', 'https://localhost', 'https://old.example:42', 'https://old.example/../', 'https://127.0.0.1', 'https://old.example/?q' ) as $url ) {
	denied( fn() => Endpoint::site( $url ), 'address' );
}
foreach ( array( '127.0.0.1', '10.1.1.1', '169.254.1.2', '::1', '::ffff:127.0.0.1', 'fe80::1', 'fc00::1', '224.0.0.1' ) as $ip ) {
	denied( fn() => Endpoint::address( array( array( 'ip' => '8.8.8.8' ), array( 'ip' => $ip ) ) ), 'address' );
}
$vault = fn( $key ) => new Vault( $root, hash( 'sha256', $key ), array() );
$out = $vault( 'ready' );
$from = 'https://old.example/cms';
$to = 'https://new.example/app';
$target = array( 'home' => 'https://new.example', 'siteurl' => $to, 'prefix' => 'new_', 'wordpress' => 'fixture' );
$pkg = 'fixture-1.ssk.zip';
copy( $pkg, $out->directory() . '/site.ssk.zip' );
Vault::checkpoint( $out->directory(), array( 'version' => 1, 'phase' => 'ready', 'portable' => true, 'id' => 'sample', 'package_size' => filesize( $pkg ) ) );
$active = true;
$source = new Source( $vault( 'grant' ), fn() => $out, static function ( $owner ) use ( &$active ) { return $active && 5 === $owner; }, $from );
$issue = fn() => $source->manage( 5, 'issue', array( 'package' => 'sample', 'to' => $to ) );
$in = $vault( 'in' );
$box = new Inbox( $in, new Inspector() );
$wire = function ( $site, $batch ) use ( $source, $from, &$claim, &$corrupt ) {
	verify( $from === $site );
	$result = array();
	foreach ( $batch as $input ) {
		if ( 'claim' === $input['verb'] ) {
			$claim = $input;
		}
		$request = SiteSkiff\Peer\Session::request( array( 'action' => 'siteskiff_peer' ) + array_map( 'strval', $input ) );
			$result[] = $source->serve( $request );
	}
	if ( ! empty( $corrupt ) && count( $result ) > 1 ) {
		$result[1]['data'] = 'bad';
	}
	return $result;
};
$receiver = fn() => new Receiver( $vault( 'session' ), $box, $wire, $target );
$offer = $issue();
$s = $receiver()->run( 'claim', array( 'from' => $from, 'code' => $offer['code'] ) );
denied( fn() => $source->serve( $claim ) );
$read = array( 'verb' => 'read', 'part' => '0' ) + $claim;
denied( fn() => $source->serve( $read ) );
denied( fn() => $source->manage( 5, 'approve', array( 'fingerprint' => 'different' ) + $s ) );
denied( fn() => $source->manage( 7, 'approve', $s ) );
denied( fn() => $receiver()->run( 'pull', $s ), 'pending' );
$active = false;
denied( fn() => $source->manage( 5, 'approve', $s ) );
$active = true;
$source->manage( 5, 'approve', $s );
$changed = static function ( $site, $batch ) use ( $wire ) {
	$r = $wire( $site, $batch );
	++$r[0]['size'];
	return $r;
};
denied( fn() => ( new Receiver( $vault( 'session' ), $box, $changed, $target ) )->run( 'pull', $s ), 'blocked' );
verify( 'empty' === $box->run( 'status', array(), $target )['phase'] );
// Hold both reader locks while another request fetches bytes. Revocation and writes must wait.
$vault( 'grant' )->reading( function () use ( $source, $s, $read, $out ) {
	$out->reading( function () use ( $source, $s, $read, $out ) {
		verify( 0 === $source->serve( $read )['part'] );
		denied( fn() => $source->manage( 5, 'revoke', $s ), 'busy' );
		denied( fn() => $out->locked( fn() => false ), 'busy' );
	} );
} );
$out->locked( fn() => denied( fn() => $source->serve( $read ), 'busy' ) );
$active = false;
denied( fn() => $source->serve( $read ) );
$active = true;
denied( fn() => $source->serve( array( 'part' => '-1' ) + $read ) );
$s = $receiver()->run( 'pull', $s );
verify( 2 === $s['width'] && ! isset( $s['token'] ) );
$corrupt = true;
denied( fn() => $receiver()->run( 'pull', $s ), 'retry' );
$s = $receiver()->run( 'status' );
verify( 1 === $s['width'] && 2 === $s['parts'] );
$corrupt = false;
while ( 'pulling' === $s['phase'] ) {
	$s = $receiver()->run( 'pull', $s );
}
verify( 'delivered' === $s['phase'] && 'inspected' === $box->run( 'status', array(), $target )['phase'] );
verify( count( file( $in->directory() . '/receipts.jsonl' ) ) === $s['parts'] );
verify( hash_file( 'sha256', $pkg ) === hash_file( 'sha256', $in->directory() . '/incoming.bin' ) );
$audit = new SiteSkiff\Peer\Audit( $in );
verify( $audit->verify() === array( 'verified' => true, 'parts' => $s['parts'], 'bytes' => filesize( $pkg ) ) );
$ledger = $in->directory() . '/receipts.jsonl';
$lines = file( $ledger );
file_put_contents( $ledger, implode( '', array_reverse( $lines ) ) );
denied( fn() => $audit->verify(), 'receipt' );
file_put_contents( $ledger, implode( '', $lines ) );
$payload = $in->directory() . '/incoming.bin';
$fp = fopen( $payload, 'r+b' );
fwrite( $fp, "\x00" );
fclose( $fp );
denied( fn() => $audit->verify(), 'receipt' );
copy( $pkg, $payload );
verify( $audit->verify()['verified'] );
denied( fn() => $source->serve( $read ) );
verify( ! str_contains( file_get_contents( $vault( 'session' )->directory() . '/state.json' ), $claim['session'] ) );
$next = $issue();
$source->manage( 5, 'revoke', $next );
verify( 'revoked' === $source->manage( 5, 'status' )['phase'] );
$issue();
$vault( 'grant' )->locked( fn( $dir, $prior ) => Vault::checkpoint( $dir, array( 'expires' => time() - 1 ) + $prior ) );
verify( 'expired' === $source->manage( 5, 'status' )['phase'] );
$issue();
$now = time();
$vault( 'grant' )->locked( fn( $dir, $prior ) => Vault::checkpoint( $dir, array(
	'phase' => 'approved', 'grant' => hash( 'sha256', $claim['session'] ), 'expires' => $now - 1,
) + $prior ) );
denied( fn() => $source->serve( $read ) );
echo "Transfer, concurrent readers, authorization, corruption, resume, isolation and expiry passed.\n";
