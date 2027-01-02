<?php
namespace SiteSkiff\Schedule;

use SiteSkiff\LocalFiles;
use SiteSkiff\{Catalog,Database,Engine,Import,Inventory,JobController,Vault};

defined( 'ABSPATH' ) || exit;

final class Runner {
	public const HOOK = 'siteskiff_local_run';
	public const KINDS = array( 'files', 'database' );

	public function __construct( private JobController $jobs, private Database\Controller $database, private ?\Closure $deliver = null ) {}

	public static function allowed(): bool {
		return JobController::allowed() && current_user_can( 'export' );
	}

	private function vault( string $kind ): Vault {
		if ( ! in_array( $kind, self::KINDS, true ) || ! self::allowed() ) {
			throw new \RuntimeException( 'denied' );
		}
		return $this->jobs->vault( null, 'schedule-' . $kind );
	}

	private function arm( string $kind, int $next ): void {
		$args = array( get_current_user_id(), $kind );
		wp_clear_scheduled_hook( self::HOOK, $args );
		if ( $next && ! wp_schedule_single_event( $next, self::HOOK, $args ) ) {
			throw new \RuntimeException( 'schedule' );
		}
	}

	public function status( string $kind ): array {
		return $this->vault( $kind )->locked( static function ( $dir, $s ) use ( $kind ) {
			$s ??= array( 'enabled' => false, 'history' => array(), 'time' => '02:00', 'day' => 0, 'zone' => wp_timezone_string() );
			$next = wp_next_scheduled( self::HOOK, array( get_current_user_id(), $kind ) );
			$s['late'] = $s['enabled'] && ( ! $next || $next + 900 < time() );
			$s['missed'] = $s['enabled'] && $s['next'] < time() && Policy::next( $s['next'], $s['time'], $s['zone'], $s['day'] ) <= time();
			return $s;
		} );
	}

	public function configure( string $kind, string $time, int $day, bool $enable ): void {
		$this->vault( $kind )->locked( function ( $dir, $s ) use ( $kind, $time, $day, $enable ) {
			$zone = wp_timezone_string();
			$next = Policy::next( time(), $time, $zone, $day );
			$this->discard_work( $kind );
			$new = array(
				'version' => 1, 'time' => $time, 'day' => $day, 'zone' => $zone, 'enabled' => $enable, 'next' => $next,
				'result' => $enable ? 'waiting' : 'disabled', 'history' => $s['history'] ?? array(), 'active' => false,
			);
			Vault::checkpoint( $dir, $new );
			$this->arm( $kind, $enable ? $next : 0 );
		} );
	}

	private function discard_work( string $kind ): void {
		$this->jobs->vault( null, 'work-' . $kind )->locked( static function ( $dir ) {
			Vault::clean( $dir );
		} );
	}

	/** Called by a WordPress event only. The saved owner must still be authorized. */
	public function cron( int $owner, string $kind ): void {
		if ( ! $owner || ! in_array( $kind, self::KINDS, true ) || ( ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return;
		}
		$previous = get_current_user_id();
		try {
			wp_set_current_user( $owner );
			if ( ! self::allowed() ) {
				return;
			}
			$this->vault( $kind )->locked( function ( $dir, $s ) use ( $kind ) {
				if ( empty( $s['enabled'] ) || $s['next'] > time() ) {
					return;
				}
				$this->arm( $kind, time() + 900 );
				$pending = $dir . '/pending';
				$published = false;
				try {
					$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
					if ( ! $free || $free < 33554432 || $this->jobs->vault( 0, 'restore-lock' )->locked( static fn( $d, $lease ) => (bool) $lease ) ) {
						throw new \RuntimeException( 'unavailable' );
					}
					if ( 'files' === $kind && ! $this->files( $pending ) ) {
						$s['active'] = true;
						$s['result'] = 'running';
						Vault::checkpoint( $dir, $s );
						$this->arm( $kind, time() + 30 );
						return;
					}
					if ( 'database' === $kind ) {
						$this->tables( $pending );
					}
					clearstatcache( true, $pending );
					$id = bin2hex( random_bytes( 12 ) );
					$receipt = array( 'at' => time(), 'bytes' => filesize( $pending ), 'hash' => hash_file( 'sha256', $pending ), 'pinned' => false );
					if ( ! $receipt['bytes'] || ! $receipt['hash'] || ! LocalFiles::publish( $pending, "$dir/$id.bin" ) ||
						hash_file( 'sha256', "$dir/$id.bin" ) !== $receipt['hash'] ) {
						throw new \RuntimeException( 'io' );
					}
					$s['history'] = array( $id => $receipt ) + $s['history'];
					$published = true;
					$published_id = $id;
					$s['result'] = 'verified';
				} catch ( \Throwable ) {
					$s['result'] = 'failed';
				}
				$this->discard_work( $kind );
				if ( is_file( $pending ) ) {
					LocalFiles::remove( $pending );
				}
				$s['active'] = false;
				$s['next'] = Policy::next( time(), $s['time'], $s['zone'], $s['day'] );
				$history = $s['history'];
				if ( $published ) {
					$s['history'] = Policy::keep( $history, $s['zone'] );
				}
				Vault::checkpoint( $dir, $s );
				foreach ( array_diff_key( $history, $s['history'] ) as $id => $record ) {
					if ( preg_match( '/^[a-f0-9]{24}$/D', $id ) ) {
						@LocalFiles::remove( "$dir/$id.bin" );
					}
				}
				$this->arm( $kind, $s['next'] );
				if ( $published && $this->deliver && isset( $s['history'][ $published_id ] ) ) {
					( $this->deliver )( $kind, $published_id, $receipt );
				}
			} );
		} catch ( \Throwable ) {
			// A missing event is surfaced in the administrator's schedule status.
		} finally {
			wp_set_current_user( $previous );
		}
	}

	private function files( string $pending ): bool {
		$engine = new Engine( $this->jobs->vault( null, 'work-files' ), new Inventory() );
		$job = $engine->command( 'status' );
		if ( 'idle' === $job['phase'] ) {
			$job = $engine->start( ( new Catalog() )->items( true ) );
		}
		$until = microtime( true ) + 5;
		while ( 'ready' !== $job['phase'] && microtime( true ) < $until ) {
			$job = $engine->command( 'tick', $job['id'], $job['revision'] );
			if ( $job['error'] ) {
				throw new \RuntimeException( 'capture' );
			}
		}
		if ( 'ready' !== $job['phase'] ) {
			return false;
		}
		$engine->download( $job['id'], static function ( $source, $length ) use ( $pending ) {
			$out = Vault::open( $pending, 'wb' );
			try {
				if ( stream_copy_to_stream( $source, $out ) !== $length ) {
					throw new \RuntimeException( 'io' );
				}
				Vault::sync( $out );
			} finally {
				LocalFiles::close( $out );
			}
		} );
		return true;
	}

	private function tables( string $pending ): void {
		$tables = array_keys( array_filter( $this->database->catalog(), static fn( $t ) => $t['enabled'] ) );
		$fp = Vault::open( $pending, 'w+b' );
		try {
			$receipt = $this->database->capture( $tables, $fp );
		} finally {
			LocalFiles::close( $fp );
		}
		$m = array( 'scope' => array( 'tables' => $tables ), 'streams' => array( 'database' => array( 'rows' => $receipt['rows'], 'records_sha256' => $receipt['sha256'] ) ) );
		Import\Streams::rows( $pending, $m, static function () {} );
	}

	public function record( string $kind, string $id, bool $pin ): void {
		$this->vault( $kind )->locked( static function ( $dir, $s ) use ( $kind, $id, $pin ) {
			if ( ! preg_match( '/^[a-f0-9]{24}$/D', $id ) || ! isset( $s['history'][ $id ] ) ) {
				throw new \InvalidArgumentException();
			}
			if ( $pin ) {
				$s['history'][ $id ]['pinned'] = ! $s['history'][ $id ]['pinned'];
				Vault::checkpoint( $dir, $s );
				return;
			}
			$path = "$dir/$id.bin";
			if ( ! is_file( $path ) || is_link( $path ) || $s['history'][ $id ]['hash'] !== hash_file( 'sha256', $path ) ) {
				throw new \RuntimeException( 'corrupt' );
			}
			\SiteSkiff\AdminRequest::private_response();
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Length: ' . filesize( $path ) );
			header( 'Content-Disposition: attachment; filename="siteskiff-' . $id . ( 'files' === $kind ? '.ssk' : '.ssdb' ) . '"' );
			LocalFiles::send( $path );
		} );
	}
}
