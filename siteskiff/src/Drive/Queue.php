<?php
namespace SiteSkiff\Drive;

use SiteSkiff\LocalFiles;

use SiteSkiff\Vault;
use SiteSkiff\Crypto\Envelope;

defined( 'ABSPATH' ) || exit;

final class Queue {
	public function __construct( private Delivery $delivery ) {}

	public static function path( string $dir, string $id ): string {
		Api::check( (bool) preg_match( '/^[a-f0-9]{32}$/D', $id ) );
		return "$dir/$id.ssx";
	}

	public static function add( array &$s, string $dir, $fp, string $kind, string $public, callable $save ): void {
		Api::check( isset( $s['credentials'] ), 'reconnect' );
		Api::check( count( $s['queue'] ) < 8, 'queue' );
		$size = fstat( $fp )['size'];
		Api::check( function_exists( 'disk_free_space' ) && disk_free_space( $dir ) > ( $size * 1.05 + 16777216 ), 'space' );
		$id = bin2hex( random_bytes( 16 ) );
		$path = self::path( $dir, $id );
		$tmp = "$dir/sealing.tmp";
		$out = Vault::open( $tmp, 'wb' );
		try {
			Envelope::seal( $fp, $out, $public );
			Vault::sync( $out );
		} finally {
			LocalFiles::close( $out );
		}
		$extension = array( 'portable' => 'ssk.zip', 'files' => 'ssk', 'database' => 'ssdb' )[ $kind ];
		$bytes = filesize( $tmp );
		$digest = hash_file( 'sha256', $tmp );
		Api::check( $digest && $bytes > 0 && $bytes <= 68719476736 && LocalFiles::publish( $tmp, $path ), 'space' );
		$s['queue'][] = array(
			'id' => $id, 'name' => gmdate( 'Ymd-His' ) . "-$id.$extension.ssx", 'kind' => $kind, 'at' => time(), 'size' => $bytes,
			'digest' => $digest, 'offset' => 0, 'recipient' => substr( hash( 'sha256', trim( $public ) ), 0, 16 ),
		);
		$save( $s );
	}

	public function work( array &$s, string $dir, callable $save ): void {
		Api::check( isset( $s['credentials'] ), 'reconnect' );
		if ( empty( $s['queue'] ) || ( $s['after'] ?? 0 ) > time() ) {
			return;
		}
		$path = self::path( $dir, $s['queue'][0]['id'] );
		try {
			if ( $this->delivery->tick( $s, $path, $save ) ) {
				$job = array_shift( $s['queue'] );
				unset( $job['uri'], $job['probe'] );
				$job['verified'] = time();
				$job['offset'] = $job['size'];
				$s['history'] = array_slice( array( $job['id'] => $job ) + $s['history'], 0, 100, true );
				$save( $s );
				@LocalFiles::remove( $path );
			}
			$s['error'] = '';
			$s['failures'] = $s['after'] = 0;
		} catch ( \Throwable $e ) {
			$s['error'] = self::error( $e );
			$s['failures'] = min( 8, 1 + ( $s['failures'] ?? 0 ) );
			$s['after'] = time() + max( (int) ( $s['credentials']['retry'] ?? 0 ), 5 * ( 2 ** $s['failures'] ) + random_int( 0, 9 ) );
			unset( $s['credentials']['retry'] );
			throw $e;
		}
	}

	public static function error( \Throwable $e ): string {
		$codes = array( 'busy', 'integrity', 'account', 'reconnect', 'settings', 'retry', 'space', 'quota', 'inbox', 'queue', 'envelope', 'revoke', 'stale' );
		return in_array( $e->getMessage(), $codes, true ) ? $e->getMessage() : 'drive';
	}

	/** A fresh authorization must start a fresh remote session. Keep the sealed local bytes. */
	public static function disconnect( array &$state ): void {
		unset( $state['credentials'], $state['public'], $state['pending'] );
		foreach ( $state['queue'] as &$entry ) {
			unset( $entry['uri'], $entry['probe'] );
			$entry['offset'] = 0;
		}
		unset( $entry );
		$state['auto'] = false;
		$state['after'] = $state['failures'] = 0;
		$state['error'] = '';
	}

	public static function status( array $s ): array {
		$summary = static fn( $job ) => array_intersect_key( $job, array_flip( array( 'id', 'at', 'kind', 'name', 'size', 'offset', 'verified', 'recipient' ) ) );
		return array(
			'connected' => isset( $s['credentials'] ), 'auto' => $s['auto'], 'error' => $s['error'], 'after' => $s['after'] ?? 0,
			'queue' => array_map( $summary, $s['queue'] ), 'history' => array_values( array_map( $summary, $s['history'] ) ),
			'last_schedule' => $s['scheduled'] ?? '', 'site' => $s['site'],
		);
	}
}
