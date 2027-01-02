<?php
namespace SiteSkiff\Peer;

use SiteSkiff\LocalFiles;

use SiteSkiff\Vault;
use SiteSkiff\Import\Inbox;

defined( 'ABSPATH' ) || exit;

final class Source {
	public function __construct(
		private Vault $session, private \Closure $packages, private \Closure $authorized, private string $site
	) {}

	private function package( array $s, ?int $part = null ): array {
		return ( $this->packages )( $s['owner'] )->reading( static function ( $dir, $job ) use ( $s, $part ) {
			Session::check( ! empty( $job['portable'] ) && 'ready' === $job['phase'] && $job['id'] === $s['package'], 'package' );
			$path = $dir . '/site.ssk.zip';
			$fp = Vault::open( $path, 'rb' );
			try {
				$size = fstat( $fp )['size'];
				Session::check( $size === $job['package_size'] && $size > 21 && $size <= 68719476736, 'package' );
				if ( null === $part ) {
					$hash = hash_init( 'sha256' );
					Session::check( hash_update_stream( $hash, $fp ) === $size, 'package' );
					return array( 'size' => $size, 'digest' => hash_final( $hash ) );
				}
				$offset = $part * Inbox::CHUNK;
				Session::check( $size === $s['size'] && $offset >= 0 && $offset < $size && 0 === fseek( $fp, $offset ) );
				$bytes = stream_get_contents( $fp, Inbox::CHUNK );
				Session::check( strlen( $bytes ) === min( Inbox::CHUNK, $size - $offset ), 'io' );
				return array( 'part' => $part, 'sha' => hash( 'sha256', $bytes ), 'data' => base64_encode( $bytes ) );
			} finally {
				LocalFiles::close( $fp );
			}
		} );
	}

	public function manage( int $owner, string $verb, array $input = array() ): array {
		return $this->session->locked( function ( $dir, $prior ) use ( $owner, $verb, $input ) {
			$s = Session::current( $dir, $prior );
			if ( 'issue' === $verb ) {
				Session::check( ! $s || isset( $s['closed'] ), 'busy' );
				Session::check( $owner > 0 && ( $this->authorized )( $owner ) );
				$to = Endpoint::site( $input['to'] );
				$from = Endpoint::site( $this->site );
				Session::check( $from !== $to, 'address' );
				$invite = bin2hex( random_bytes( 32 ) );
				$s = array(
					'version' => 1, 'owner' => $owner, 'id' => bin2hex( random_bytes( 16 ) ), 'phase' => 'issued',
					'package' => $input['package'], 'from' => $from, 'to' => $to, 'invite' => hash( 'sha256', $invite ),
				);
				$s += $this->package( $s );
				$s['expires'] = time() + 600;
				Vault::checkpoint( $dir, $s );
				return Session::view( $s ) + array( 'code' => 'ssk1.' . base64_encode( json_encode( array( $from, $to, $invite ), JSON_THROW_ON_ERROR ) ) );
			}
			if ( 'status' === $verb ) {
				return $s && $s['owner'] !== $owner ? array( 'phase' => isset( $s['closed'] ) ? 'empty' : 'occupied' ) : Session::view( $s );
			}
			Session::check( $s && $s['owner'] === $owner && $s['id'] === $input['id'] && ! isset( $s['closed'] ) );
			if ( 'revoke' === $verb ) {
				return Session::view( Session::close( $dir, $s, 'revoked' ) );
			}
			Session::check( 'approve' === $verb && ( $this->authorized )( $owner ) && 'pending' === $s['phase'] && hash_equals( $s['fingerprint'], $input['fingerprint'] ) );
			$s['phase'] = 'approved';
			$s['expires'] = time() + 7200;
			Vault::checkpoint( $dir, $s );
			return Session::view( $s );
		} );
	}

	public function serve( array $input ): array {
		$token = Session::key( $input['session'] ?? null );
		// Parallel chunks share both locks. Expiry is checked without writing until an exclusive operation.
		$read = 'read' === ( $input['verb'] ?? null );
		$operation = function ( $dir, $prior ) use ( $input, $token, $read ) {
			$s = $read ? $prior : Session::current( $dir, $prior );
			Session::check( ! $read || ( $s && $s['expires'] > time() ) );
			Session::check( $s && ! isset( $s['closed'] ) && $s['from'] === $this->site && $s['to'] === ( $input['to'] ?? null ) );
			$hash = hash( 'sha256', $token );
			$verb = $input['verb'] ?? '';
			if ( 'claim' === $verb && 'issued' === $s['phase'] ) {
				Session::check( hash_equals( $s['invite'], hash( 'sha256', Session::key( $input['invite'] ?? null ) ) ) );
				Session::check( ( $this->authorized )( $s['owner'] ) );
				unset( $s['invite'] );
				$s['grant'] = $hash;
				$s['phase'] = 'pending';
				$s['fingerprint'] = Session::fingerprint( $token, $s['from'], $s['to'], $s['digest'] );
				Vault::checkpoint( $dir, $s );
				return Session::view( $s );
			}
			Session::check( isset( $s['grant'] ) && hash_equals( $s['grant'], $hash ) && ( $this->authorized )( $s['owner'] ) );
			if ( 'cancel' === $verb ) {
				return Session::view( Session::close( $dir, $s, 'revoked' ) );
			}
			if ( 'poll' === $verb ) {
				return Session::view( $s );
			}
			Session::check( 'approved' === $s['phase'] );
			if ( 'finish' === $verb && $s['digest'] === ( $input['digest'] ?? null ) ) {
				return Session::view( Session::close( $dir, $s, 'delivered' ) );
			}
			$n = filter_var( $input['part'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => 65535 ) ) );
			Session::check( 'read' === $verb && false !== $n );
			return $this->package( $s, $n );
		};
		return $read ? $this->session->reading( $operation ) : $this->session->locked( $operation );
	}
}
