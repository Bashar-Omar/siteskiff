<?php
namespace SiteSkiff\Import;

use SiteSkiff\LocalFiles;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

/** One administrator-owned inbox, independent of the outbound snapshot slot. */
final class Inbox {
	public const CHUNK = 1048576;
	private const MIN_CHUNK = 16384;
	private const FORM_OVERHEAD = 8192;

	/** The browser's multipart limit is independent of direct peer transfers. */
	public static function upload_limit( int $max_bytes ): int {
		$available = min( self::CHUNK, $max_bytes - self::FORM_OVERHEAD );
		return $available >= self::MIN_CHUNK ? $available : 0;
	}

	private const FILES = array( 'unlocked.bin', 'receipts.jsonl', 'files.bin', 'database.bin', 'incoming.bin', 'state.tmp', 'state.json' );

	public function __construct( private Vault $vault, private Inspector $inspector ) {}

	public static function summary( ?array $s ): array {
		if ( ! $s ) {
			return array( 'phase' => 'empty' );
		}
		$summary = array_intersect_key( $s, array_flip( array( 'phase', 'id', 'size', 'received', 'chain', 'report', 'revision', 'chunk', 'transfer' ) ) );
		if ( isset( $s['manifest'] ) ) {
			$summary['source'] = array_intersect_key( $s['manifest']['scope'], array_flip( array( 'home', 'siteurl', 'wordpress' ) ) );
			$summary['destination'] = array_intersect_key( $s['target'], array_flip( array( 'home', 'siteurl' ) ) );
		}
		if ( isset( $s['plan'] ) ) {
			$summary['restore'] = \SiteSkiff\Restore\Coordinator::report( $s );
			$summary['report']['current_restore'] = $summary['restore'];
		}
		return $summary;
	}

	private static function remove( string $dir ): void {
		foreach ( self::FILES as $file ) {
			if ( is_file( $dir . '/' . $file ) && ! LocalFiles::remove( $dir . '/' . $file ) ) {
				throw new \RuntimeException( 'io' );
			}
		}
	}

	public function expire(): bool {
		return $this->vault->locked( static function ( $dir, $s ) {
			if ( $s && $s['updated'] < time() - 86400 && in_array( $s['phase'], array( 'receiving', 'uploaded', 'encrypted', 'invalid', 'inspected' ), true ) ) {
				self::remove( $dir );
				return false;
			}
			return $s && in_array( $s['phase'], array( 'receiving', 'uploaded', 'encrypted', 'invalid', 'inspected' ), true );
		} );
	}

	public function run( string $command, array $input, array $target, string $chunk = '', ?array $transfer = null ): array {
		return $this->vault->locked( function ( $dir, $s ) use ( $command, $input, $target, $chunk, $transfer ) {
			if ( 'status' === $command ) {
				return self::summary( $s );
			}
			if ( 'begin' === $command ) {
				if ( $s ) {
					throw new \RuntimeException( 'stale' );
				}
				$size = filter_var( $input['size'] ?? 0, FILTER_VALIDATE_INT );
				Streams::check( $size && $size > 21 && $size <= 68719476736 );
				$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
				if ( false === $free || $free < $size * 2.2 + 16777216 ) {
					throw new \RuntimeException( 'space' );
				}
				self::remove( $dir );
				$s = array(
					'version' => 1, 'phase' => 'receiving', 'id' => bin2hex( random_bytes( 16 ) ), 'size' => $size,
					'received' => 0, 'revision' => 0, 'chain' => '', 'chunk' => min( self::CHUNK, (int) ( $input['limit'] ?? self::CHUNK ) ),
				);
				Streams::check( $s['chunk'] >= self::MIN_CHUNK );
				if ( $transfer ) {
					$s['transfer'] = $transfer['id'];
					$s['expected'] = $transfer['digest'];
					$s['ledger'] = 0;
				}
			} else {
				if ( ! $s || ( $input['id'] ?? '' ) !== $s['id'] || (int) ( $input['revision'] ?? -1 ) !== $s['revision'] ) {
					throw new \RuntimeException( 'stale' );
				}
				if ( 'discard' === $command && in_array( $s['phase'], array( 'receiving', 'uploaded', 'encrypted', 'invalid', 'inspected' ), true ) ) {
					self::remove( $dir );
					return self::summary( null );
				}
				if ( 'chunk' === $command && 'receiving' === $s['phase'] ) {
					$hash = hash( 'sha256', $chunk );
					if ( $hash !== ( $input['digest'] ?? '' ) || (int) ( $input['offset'] ?? -1 ) !== $s['received'] ||
						strlen( $chunk ) !== min( $s['chunk'], $s['size'] - $s['received'] ) ) {
						throw new \RuntimeException( 'stale' );
					}
					$fp = Vault::append_at( $dir . '/incoming.bin', $s['received'] );
					try {
						Vault::write( $fp, $chunk );
						Vault::sync( $fp );
					} finally {
						LocalFiles::close( $fp );
					}
					if ( isset( $s['transfer'] ) ) {
						$fp = Vault::append_at( $dir . '/receipts.jsonl', $s['ledger'] );
						try {
							Vault::write( $fp, json_encode( array( 'at' => time(), 'offset' => $s['received'], 'bytes' => strlen( $chunk ), 'sha256' => $hash ), JSON_THROW_ON_ERROR ) . "\n" );
							Vault::sync( $fp );
							$s['ledger'] = ftell( $fp );
						} finally {
							LocalFiles::close( $fp );
						}
					}
					$s['received'] += strlen( $chunk );
					$s['chain'] = hash( 'sha256', $s['chain'] . $hash );
					if ( $s['received'] === $s['size'] ) {
						$s['phase'] = isset( $s['expected'] ) && ! hash_equals( $s['expected'], hash_file( 'sha256', $dir . '/incoming.bin' ) ) ? 'invalid' : 'uploaded';
						if ( 'uploaded' === $s['phase'] && "SSX1\r\n" === file_get_contents( $dir . '/incoming.bin', false, null, 0, 6 ) ) {
							$s['phase'] = 'encrypted';
						}
					}
				} elseif ( 'unlock' === $command && 'encrypted' === $s['phase'] ) {
					$s += \SiteSkiff\Crypto\Unlock::inspect( $this->inspector, $dir, $s['size'], $input['key'], $target );
					$s['phase'] = 'inspected';
				} elseif ( 'inspect' === $command && 'uploaded' === $s['phase'] ) {
					try {
						Streams::check( filesize( $dir . '/incoming.bin' ) === $s['size'] );
						$s += $this->inspector->inspect( $dir, $target );
						$s['phase'] = 'inspected';
					} catch ( \Throwable ) {
						$s['phase'] = 'invalid';
					}
				} else {
					throw new \RuntimeException( 'stale' );
				}
				++$s['revision'];
			}
			Vault::checkpoint( $dir, $s );
			return self::summary( $s );
		} );
	}
}
