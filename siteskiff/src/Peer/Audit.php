<?php
namespace SiteSkiff\Peer;

use SiteSkiff\LocalFiles;

use SiteSkiff\Import\Inbox;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** Re-read a completed inbox under a shared lock. Return no identifiers or secrets. */
final class Audit {
	public function __construct( private Vault $inbox ) {}

	public function verify(): array {
		return $this->inbox->reading( static function ( $dir, $state ) {
			Session::check( 'inspected' === ( $state['phase'] ?? null ) && isset( $state['transfer'], $state['expected'] ), 'not_ready' );
			$size = $state['size'];
			Session::check( is_int( $size ) && $size > 21 && $size <= 68719476736 && $state['received'] === $size
				&& Inbox::CHUNK === $state['chunk'], 'incomplete' );
			$file = Vault::open( $dir . '/incoming.bin', 'rb' );
			try {
				$log = Vault::open( $dir . '/receipts.jsonl', 'rb' );
				try {
					Session::check( fstat( $file )['size'] === $size && fstat( $log )['size'] === $state['ledger'], 'length' );
					$parts = self::review( $file, $log, $state );
					return array( 'verified' => true, 'parts' => $parts, 'bytes' => $size );
				} finally {
					LocalFiles::close( $log );
				}
			} finally {
				LocalFiles::close( $file );
			}
		} );
	}

	private static function review( $file, $log, array $state ): int {
		$whole = hash_init( 'sha256' );
		$chain = '';
		$parts = 0;
		for ( $offset = 0; $offset < $state['size']; $offset += $count ) {
			$count = min( Inbox::CHUNK, $state['size'] - $offset );
			$line = fgets( $log, 513 );
			Session::check( false !== $line && str_ends_with( $line, "\n" ), 'receipt' );
			$row = json_decode( $line, true, 4, JSON_THROW_ON_ERROR );
			Session::check( ( $row['offset'] ?? null ) === $offset && ( $row['bytes'] ?? null ) === $count, 'receipt' );
			$bytes = stream_get_contents( $file, $count );
			Session::check( is_string( $bytes ) && strlen( $bytes ) === $count, 'length' );
			$digest = hash( 'sha256', $bytes );
			Session::check( $digest === ( $row['sha256'] ?? null ), 'receipt' );
			$chain = hash( 'sha256', $chain . $digest );
			hash_update( $whole, $bytes );
			++$parts;
		}
		Session::check( ftell( $log ) === $state['ledger'] && $state['chain'] === $chain, 'receipt' );
		Session::check( hash_final( $whole ) === $state['expected'], 'digest' );
		return $parts;
	}
}
