<?php
namespace SiteSkiff\Lab;

use SiteSkiff\LocalFiles;

defined( 'ABSPATH' ) || exit;

/** A checkpoint authorizes reuse of one exact ordered prefix and at most one in-flight table. */
final class ReplicaJournal {
	private array $state;
	public function __construct( private string $dir, private string $plan, bool $resume ) {
		if ( $resume ) {
			$this->state = self::read( $dir . '/progress.json' );
			PrivateFile::check( $plan === $this->state['plan'], 'changed_plan' );
		} else {
			$this->save( 0, null );
		}
	}

	public static function read( string $file ): array {
		$record = PrivateFile::read( $file );
		$signature = $record['signature'] ?? '';
		unset( $record['signature'] );
		PrivateFile::check( hash_equals( hash_hmac( 'sha256', serialize( $record ), wp_salt( 'nonce' ) ), $signature ), 'receipt' );
		return $record;
	}

	public static function write( string $path, array $record ): void {
		PrivateFile::check( ! is_link( $path ), 'journal' );
		$record['signature'] = hash_hmac( 'sha256', serialize( $record ), wp_salt( 'nonce' ) );
		$temp = $path . '.' . bin2hex( random_bytes( 8 ) );
		PrivateFile::write( $temp, $record );
		PrivateFile::check( LocalFiles::publish( $temp, $path ), 'journal' );
	}

	public function save( int $done, ?string $active ): void {
		$this->state = array( 'plan' => $this->plan, 'done' => $done, 'active' => $active );
		self::write( $this->dir . '/progress.json', $this->state );
	}

	public function completed( array $expected, array $actual ): int {
		$n = $this->state['done'];
		$active = $this->state['active'];
		PrivateFile::check( array_slice( $expected, 0, count( $actual ) ) === $actual &&
			( null === $active || ( $expected[ $n ] ?? null ) === $active ) &&
			count( $actual ) >= $n && count( $actual ) <= $n + (int) ( null !== $active ), 'unexpected_tables' );
		return $n;
	}
}
