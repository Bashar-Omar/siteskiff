<?php
namespace SiteSkiff\Peer;

use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

final class Session {
	public static function check( bool $ok, string $code = 'denied' ): void {
		if ( ! $ok ) {
			throw new \RuntimeException( $code );
		}
	}

	public static function key( mixed $input ): string {
		self::check( is_string( $input ) && preg_match( '/^[a-f0-9]{64}$/D', $input ) );
		return $input;
	}

	public static function fingerprint( string $token, string $from, string $to, string $digest ): string {
		return strtoupper( implode( '-', str_split( substr( hash( 'sha256', implode( '|', array( $token, $from, $to, $digest ) ) ), 0, 16 ), 4 ) ) );
	}

	public static function close( string $dir, array $s, string $phase ): array {
		unset( $s['invite'], $s['grant'], $s['token'] );
		$s['phase'] = $phase;
		$s['closed'] = time();
		Vault::checkpoint( $dir, $s );
		return $s;
	}

	public static function current( string $dir, ?array $s ): ?array {
		if ( $s && isset( $s['closed'] ) && time() - $s['closed'] >= 86400 ) {
			Vault::clean( $dir );
			return null;
		}
		if ( $s && ! isset( $s['closed'] ) && $s['expires'] <= time() ) {
			return self::close( $dir, $s, 'expired' );
		}
		return $s;
	}

	public static function view( ?array $s ): array {
		return $s ? array_intersect_key( $s, array_flip( array(
			'id', 'phase', 'from', 'to', 'expires', 'fingerprint', 'size', 'digest', 'received', 'closed', 'width', 'parts', 'package',
		) ) ) : array( 'phase' => 'empty' );
	}
}
