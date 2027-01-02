<?php
namespace SiteSkiff\Drive;

use SiteSkiff\LocalFiles;

use SiteSkiff\JobController;
use SiteSkiff\Vault;
use SiteSkiff\Import\{Controller as Import, Inbox, Inspector};

defined( 'ABSPATH' ) || exit;

final class Controller {
	public const COPY = 'siteskiff_drive_copy';
	public const HOOK = 'siteskiff_drive_tick';

	public function __construct( private JobController $jobs ) {}

	public static function configured(): bool {
		return extension_loaded( 'sodium' ) && self::has_settings() && str_starts_with( site_url(), 'https://' );
	}

	public static function has_settings(): bool {
		if ( WebClient::enabled() ) {
			return WebClient::ready();
		}
		return defined( 'SITESKIFF_DRIVE_ID' ) && defined( 'SITESKIFF_DRIVE_SECRET' ) && defined( 'SITESKIFF_DRIVE_KEY' )
			&& SITESKIFF_DRIVE_ID && SITESKIFF_DRIVE_SECRET && preg_match( '/^[a-f0-9]{64}$/D', SITESKIFF_DRIVE_KEY );
	}

	public static function redirect(): string {
		return admin_url( 'admin-post.php?action=siteskiff_drive_callback', 'https' );
	}

	private function api( array $state ): Api {
		if ( WebClient::enabled() ) {
			Api::check( isset( $state['web']['id'], $state['web']['secret'] ), 'settings' );
			return new Api( $state['web']['id'], $state['web']['secret'], self::redirect(), \Closure::fromCallable( array( Api::class, 'http' ) ) );
		}
		return new Api( SITESKIFF_DRIVE_ID, SITESKIFF_DRIVE_SECRET, self::redirect(), \Closure::fromCallable( array( Api::class, 'http' ) ) );
	}

	private function store(): Store {
		if ( WebClient::enabled() ) {
			return WebClient::store();
		}
		Api::check( Import::allowed() && self::configured(), 'settings' );
		$key = hash_hmac( 'sha256', site_url() . '|' . get_current_user_id() . '|drive-v1', hex2bin( SITESKIFF_DRIVE_KEY ), true );
		return new Store( $this->jobs->vault( null, 'drive' ), $key );
	}

	/** No OAuth values or remote requests on the dashboard. */
	public function overview(): array {
		if ( ! Import::allowed() || ( ! WebClient::enabled() && ! self::configured() ) ) {
			return array( 'connected' => false, 'pending' => 0, 'error' => '' );
		}
		return $this->store()->locked( static fn( $s ) => array(
			'connected' => isset( $s['credentials'] ), 'pending' => count( $s['queue'] ), 'error' => $s['error'],
		) );
	}

	public function callback(): void {
		$result = 'reconnect';
		try {
			Api::check( Import::allowed() && is_ssl() && 'GET' === \SiteSkiff\AdminRequest::method() );
			// The provider cannot issue a WordPress nonce. Api::exchange consumes the
			// one-time state bound to this session before redeeming the OAuth code.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Google returns single-use, session-bound OAuth state verified in Api::exchange before redemption.
			$query = wp_unslash( $_GET );
			$state = $query['state'] ?? null;
			$code = $query['code'] ?? null;
			Api::check( is_string( $state ) && preg_match( '/^[a-f0-9]{64}$/D', $state ) && ! isset( $query['error'] )
				&& is_string( $code ) && preg_match( '/^[!-~]{1,4096}$/D', $code ), 'reconnect' );
			$this->store()->locked( function ( &$s, $dir, $save ) use ( $state, $code ) {
				$this->api( $s )->exchange( $s, wp_get_session_token(), $state, $code, $save );
				$this->arm( $s );
			} );
			$result = 'connected';
		} catch ( \Throwable $e ) {
			$result = Queue::error( $e );
		}
		\SiteSkiff\AdminRequest::private_response();
		wp_safe_redirect( admin_url( 'admin.php?page=siteskiff&view=drive&drive=' . $result . '#ss-cloud' ) );
		exit;
	}

	private function arm( array $s ): void {
		$args = array( get_current_user_id() );
		if ( $s['queue'] && isset( $s['credentials'] ) && ( ! $s['error'] || ( 'retry' === $s['error'] && ( $s['failures'] ?? 0 ) < 6 ) )
			&& ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( max( time() + 10, $s['after'] ?? 0 ), self::HOOK, $args );
		}
	}

	public function cron( int $owner ): void {
		if ( $owner <= 0 || ! ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return;
		}
		$previous = get_current_user_id();
		try {
			wp_set_current_user( $owner );
			$this->store()->locked( function ( &$s, $dir, $save ) {
				if ( ! empty( $s['error'] ) && ( 'retry' !== $s['error'] || $s['failures'] >= 6 ) ) {
					return;
				}
				try {
					( new Queue( new Delivery( $this->api( $s ) ) ) )->work( $s, $dir, $save );
				} finally {
					$this->arm( $s );
				}
			} );
		} catch ( \Throwable $e ) {
			if ( 'busy' === $e->getMessage() ) {
				wp_schedule_single_event( time() + 60, self::HOOK, array( $owner ) );
			}
		} finally {
			wp_set_current_user( $previous );
		}
	}

	private function defer( int $owner, string $kind, string $id, int $attempt ): void {
		if ( $attempt < 4 ) {
			wp_schedule_single_event( time() + 60 * ( 2 ** $attempt ), self::COPY, array( $owner, $kind, $id, $attempt + 1 ) );
		}
	}

	public function retry_copy( int $owner, string $kind, string $id, int $attempt ): void {
		if ( $owner <= 0 || $attempt < 1 || $attempt > 4 || ! in_array( $kind, array( 'files', 'database' ), true )
			|| ! ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return;
		}
		$previous = get_current_user_id();
		try {
			wp_set_current_user( $owner );
			Api::check( Import::allowed() );
			$this->jobs->vault( null, 'schedule-' . $kind )->locked( function ( $dir, $s ) use ( $kind, $id, $attempt ) {
				if ( isset( $s['history'][ $id ] ) ) {
					$this->scheduled( $kind, $id, $s['history'][ $id ], $attempt );
				}
			} );
		} catch ( \Throwable $e ) {
			if ( 'busy' === $e->getMessage() ) {
				$this->defer( $owner, $kind, $id, $attempt );
			}
		} finally {
			wp_set_current_user( $previous );
		}
	}

	/** Called inside the local schedule lock, after verified publication and retention. */
	public function scheduled( string $kind, string $id, array $receipt, int $attempt = 0 ): void {
		// For web clients, acquire the queue lock only inside the retry boundary below.
		if ( ( ! WebClient::enabled() && ! self::configured() ) || ! in_array( $kind, array( 'files', 'database' ), true ) || ! preg_match( '/^[a-f0-9]{24}$/D', $id ) ) {
			return;
		}
		try {
			$this->store()->locked( function ( &$s, $dir, $save ) use ( $id, $kind, $receipt ) {
				if ( ! isset( $s['credentials'] ) || ! $s['auto'] || $receipt['at'] < $s['enabled_at'] || in_array( $id, $s['copied'] ?? array(), true ) ) {
					return;
				}
				try {
					$path = $this->jobs->vault( null, 'schedule-' . $kind )->directory() . "/$id.bin";
					$fp = Vault::open( $path, 'rb' );
					try {
						Api::check( hash_equals( $receipt['hash'], hash_file( 'sha256', $path ) ), 'integrity' );
						Queue::add( $s, $dir, $fp, $kind, $s['public'], $save );
					} finally {
						LocalFiles::close( $fp );
					}
					$s['copied'] = array_slice( array_merge( array( $id ), $s['copied'] ?? array() ), 0, 100 );
					$s['scheduled'] = 'queued';
					$this->arm( $s );
				} catch ( \Throwable $e ) {
					$s['scheduled'] = Queue::error( $e );
				}
			} );
		} catch ( \Throwable $e ) {
			if ( 'busy' === $e->getMessage() ) {
				$this->defer( get_current_user_id(), $kind, $id, $attempt );
			}
		}
	}

	private function command( string $op, array $input ): array {
		if ( 'status' === $op ) {
			$job = $this->jobs->engine()->command( 'status' );
			$package = 'ready' === $job['phase'] && ! empty( $job['portable'] ) ? $job['id'] : '';
			$cloud = self::configured() ? $this->store()->locked( static fn( $s ) => Queue::status( $s ) ) : null;
			return compact( 'package', 'cloud' );
		}
		return $this->store()->locked( function ( &$s, $dir, $save ) use ( $op, $input ) {
			$api = $this->api( $s );
			$delivery = new Delivery( $api );
			$id = $input['id'] ?? '';
			if ( 'connect' === $op ) {
				return array( 'url' => $api->authorize( $s, wp_get_session_token() ) );
			}
			if ( in_array( $op, array( 'disconnect', 'forget' ), true ) ) {
				if ( 'disconnect' === $op ) {
					$api->revoke( $s );
				}
				Queue::disconnect( $s );
				if ( WebClient::enabled() && ( 'disconnect' !== $op || '1' !== ( $input['keep'] ?? '' ) ) ) {
					unset( $s['web'] );
				}
				$save( $s );
				wp_clear_scheduled_hook( self::HOOK, array( get_current_user_id() ) );
				return Queue::status( $s );
			}
			if ( 'drop' === $op ) {
				Api::check( isset( $s['queue'][0] ) && $s['queue'][0]['id'] === $id, 'stale' );
				$path = Queue::path( $dir, $id );
				array_shift( $s['queue'] );
				$s['after'] = $s['failures'] = 0;
				$s['error'] = '';
				$save( $s );
				if ( is_file( $path ) ) {
					LocalFiles::remove( $path );
				}
				$this->arm( $s );
				return Queue::status( $s );
			}
			Api::check( isset( $s['credentials'] ), 'reconnect' );
			$public = trim( $input['recipient'] ?? '' );
			if ( 'schedule' === $op ) {
				if ( '1' === ( $input['enable'] ?? '' ) ) {
					Api::check( str_starts_with( $public, 'SSK-PUBLIC-1.' ) && 32 === strlen( base64_decode( substr( $public, 13 ), true ) ?: '' ), 'envelope' );
					$s['public'] = $public;
					$s['auto'] = true;
					$s['enabled_at'] = time();
				} else {
					unset( $s['public'] );
					$s['auto'] = false;
				}
			} elseif ( 'upload' === $op ) {
				$this->jobs->engine()->download( $id, static function ( $fp, $size, $portable ) use ( &$s, $public, $dir, $save ) {
					Api::check( $portable );
					Queue::add( $s, $dir, $fp, 'portable', $public, $save );
				} );
			} elseif ( 'receive' === $op ) {
				Api::check( isset( $s['history'][ $id ] ), 'stale' );
				$this->jobs->schedule( get_current_user_id() );
				$inbox = new Inbox( $this->jobs->vault( null, 'inbox' ), new Inspector() );
				return $delivery->receive( $s, $s['history'][ $id ], $inbox, Import::target() );
			} elseif ( 'tick' === $op ) {
				try {
					( new Queue( $delivery ) )->work( $s, $dir, $save );
				} finally {
					$this->arm( $s );
				}
			} else {
				throw new \RuntimeException();
			}
			$this->arm( $s );
			return Queue::status( $s );
		} );
	}

	public function ajax(): void {
		$data = \SiteSkiff\AdminRequest::verify( 'siteskiff_drive', 'nonce', is_ssl() && Import::allowed() );
		try {
			wp_send_json_success( $this->command( $data['command'] ?? '', $data ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( Queue::error( $e ), 400 );
		}
	}
}
