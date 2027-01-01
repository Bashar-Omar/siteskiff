<?php
namespace SiteSkiff\Peer;

use SiteSkiff\Import\Inbox;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** The inbox checkpoint is authoritative even if the controller dies before saving progress. */
final class Receiver {
	public function __construct( private Vault $session, private Inbox $inbox, private \Closure $send, private array $target ) {}

	private function request( array $s, string $verb, array $extra = array() ): array {
		return array( 'verb' => $verb, 'session' => $s['token'], 'to' => $s['to'] ) + $extra;
	}

	private function call( array $s, string $verb, array $extra = array() ): array {
		return ( $this->send )( $s['from'], array( $this->request( $s, $verb, $extra ) ) )[0];
	}

	private function claim( string $dir, array $input ): array {
		$code = trim( $input['code'] );
		Session::check( str_starts_with( $code, 'ssk1.' ) && strlen( $code ) < 1800, 'address' );
		$data = json_decode( base64_decode( substr( $code, 5 ), true ) ?: '', true, 3 );
		Session::check( is_array( $data ) && array_is_list( $data ) && 3 === count( $data ), 'address' );
		[ $from, $to, $invite ] = $data;
		Session::check( is_string( $from ) && is_string( $to ) && is_string( $invite ), 'address' );
		Session::check( Endpoint::site( $input['from'] ) === $from && $from !== $to && Endpoint::site( $this->target['siteurl'] ) === $to, 'address' );
		Session::check( 'empty' === $this->inbox->run( 'status', array(), $this->target )['phase'], 'occupied' );
		$s = array(
			'version' => 1, 'phase' => 'pending', 'from' => $from, 'to' => $to, 'token' => bin2hex( random_bytes( 32 ) ),
			'width' => 1, 'received' => 0, 'parts' => 0, 'expires' => time() + 600,
		);
		$r = $this->call( $s, 'claim', array( 'invite' => Session::key( $invite ) ) );
		Session::check( 'pending' === $r['phase'] && is_int( $r['size'] ) && $r['size'] > 21 && $r['size'] <= 68719476736
			&& is_string( $r['id'] ) && preg_match( '/^[a-f0-9]{32}$/D', $r['id'] ) );
		$s['digest'] = Session::key( $r['digest'] );
		$s['size'] = $r['size'];
		$s['id'] = $r['id'];
		$s['fingerprint'] = Session::fingerprint( $s['token'], $from, $to, $s['digest'] );
		Session::check( hash_equals( $s['fingerprint'], $r['fingerprint'] ) );
		$s['expires'] = min( $s['expires'], (int) $r['expires'] );
		Vault::checkpoint( $dir, $s );
		return Session::view( $s );
	}

	public function run( string $verb, array $input = array() ): array {
		return $this->session->locked( function ( $dir, $prior ) use ( $verb, $input ) {
			$s = Session::current( $dir, $prior );
			if ( 'status' === $verb ) {
				return Session::view( $s );
			}
			if ( 'claim' === $verb ) {
				Session::check( ! $s || isset( $s['closed'] ), 'busy' );
				return $this->claim( $dir, $input );
			}
			Session::check( $s && ! isset( $s['closed'] ) && $s['id'] === $input['id'] && $this->target['siteurl'] === $s['to'] );
			if ( 'cancel' === $verb ) {
				try {
					$r = $this->call( $s, 'cancel' );
					Session::check( 'revoked' === $r['phase'] && $s['id'] === ( $r['id'] ?? null ) );
					$phase = 'revoked';
				} catch ( \Throwable ) {
					$phase = 'closed_locally';
				}
				return Session::view( Session::close( $dir, $s, $phase ) );
			}
			Session::check( 'pull' === $verb && hash_equals( $s['fingerprint'], $input['fingerprint'] ) );
			if ( 'pending' === $s['phase'] ) {
				$r = $this->call( $s, 'poll' );
				Session::check( 'approved' === $r['phase'] && $s['digest'] === $r['digest'] && $s['id'] === $r['id'], 'pending' );
				Session::check( $s['size'] === ( $r['size'] ?? null ) && ( $r['fingerprint'] ?? null ) === $s['fingerprint']
					&& ( $r['from'] ?? null ) === $s['from'] && ( $r['to'] ?? null ) === $s['to'], 'blocked' );
				$s['phase'] = 'pulling';
				$s['expires'] = min( time() + 7200, (int) $r['expires'] );
				Session::check( $s['expires'] > time() );
				Vault::checkpoint( $dir, $s );
			}
			$box = $this->inbox->run( 'status', array(), $this->target );
			if ( 'empty' === $box['phase'] && ! isset( $s['inbox'] ) ) {
				$box = $this->inbox->run( 'begin', $s, $this->target, '', $s );
			}
			Session::check( $s['id'] === ( $box['transfer'] ?? '' ) && ( $s['inbox'] ?? $box['id'] ) === $box['id'], 'occupied' );
			$s['inbox'] = $box['id'];
			if ( 'receiving' === $box['phase'] ) {
				$start = microtime( true );
				$index = intdiv( $box['received'], Inbox::CHUNK );
				$requests = array();
				for ( $n = $index; $n < $index + $s['width'] && $n * Inbox::CHUNK < $s['size']; ++$n ) {
					$requests[] = $this->request( $s, 'read', array( 'part' => $n ) );
				}
				try {
					$responses = ( $this->send )( $s['from'], $requests );
					Session::check( count( $responses ) === count( $requests ), 'retry' );
					foreach ( $responses as $part ) {
						$bytes = base64_decode( $part['data'] ?? '', true );
						Session::check( $index++ === ( $part['part'] ?? null ) && false !== $bytes &&
							hash( 'sha256', $bytes ) === ( $part['sha'] ?? null ) && strlen( $bytes ) === min( Inbox::CHUNK, $s['size'] - $box['received'] ), 'retry' );
						$box = $this->inbox->run( 'chunk', $box + array( 'offset' => $box['received'], 'digest' => $part['sha'] ), $this->target, $bytes );
						$s['received'] = $box['received'];
						$s['parts'] = $box['revision'];
					}
					$s['width'] = microtime( true ) - $start < 3 ? min( 3, $s['width'] + 1 ) : 1;
				} catch ( \Throwable $error ) {
					$s['width'] = 1;
					Vault::checkpoint( $dir, $s );
					throw $error;
				}
				Vault::checkpoint( $dir, $s );
			}
			if ( 'receiving' === $box['phase'] ) {
				return Session::view( $s );
			}
			$s['received'] = $box['received'];
			$s['parts'] = (int) ceil( $box['received'] / Inbox::CHUNK );
			$valid = in_array( $box['phase'], array( 'uploaded', 'inspected' ), true );
			try {
				$r = $this->call( $s, $valid ? 'finish' : 'cancel', array( 'digest' => $s['digest'] ) );
				Session::check( ( $valid ? 'delivered' : 'revoked' ) === $r['phase'] && $s['id'] === ( $r['id'] ?? null )
					&& $s['digest'] === ( $r['digest'] ?? null ) );
				$phase = $valid ? 'delivered' : 'rejected';
			} catch ( \Throwable ) {
				$phase = 'closed_locally';
			}
			$s = Session::close( $dir, $s, $phase );
			if ( 'uploaded' === $box['phase'] ) {
				$report = $this->inbox->run( 'inspect', $box, $this->target );
				if ( 'invalid' === $report['phase'] ) {
					$s = Session::close( $dir, $s, 'rejected' );
				}
			}
			return Session::view( $s );
		} );
	}
}
