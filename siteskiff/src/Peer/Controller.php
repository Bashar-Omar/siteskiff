<?php
namespace SiteSkiff\Peer;

use SiteSkiff\JobController;
use SiteSkiff\Import\{Controller as Import, Inbox, Inspector};

defined( 'ABSPATH' ) || exit;

final class Controller {
	public function __construct( private JobController $jobs ) {}

	private function source(): Source {
		return new Source(
			$this->jobs->vault( 0, 'peer-source' ),
			fn( $owner ) => $this->jobs->vault( $owner ),
			static function ( $owner ) {
				foreach ( array( 'manage_options', 'install_plugins', 'install_themes', 'export', 'import' ) as $cap ) {
					if ( ! user_can( $owner, $cap ) ) {
						return false;
					}
				}
				return true;
			},
			site_url()
		);
	}

	private function receiver(): Receiver {
		return new Receiver(
			$this->jobs->vault( null, 'peer-target' ),
			new Inbox( $this->jobs->vault( null, 'inbox' ), new Inspector() ),
			\Closure::fromCallable( new Endpoint() ), Import::target()
		);
	}

	public function status(): array {
		Session::check( Import::allowed() );
		$job = $this->jobs->engine()->command( 'status' );
		return array(
			'source' => $this->source()->manage( get_current_user_id(), 'status' ),
			'target' => $this->receiver()->run( 'status' ),
			'package' => 'ready' === $job['phase'] && ! empty( $job['portable'] ) ? $job['id'] : '',
		);
	}

	/** Public machine endpoint. Never dispatch a WordPress management command here. */
	public function peer(): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		try {
			Session::check( is_ssl() && 'POST' === $_SERVER['REQUEST_METHOD'] && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) <= 4096 );
			$data = wp_unslash( $_POST );
			Session::check( is_string( $data['session'] ?? null ) );
			$key = 'ssk_peer_' . substr( hash( 'sha256', $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 24 );
			$hits = (int) get_transient( $key );
			if ( $hits >= 12 ) {
				wp_send_json_error( 'slow', 429 );
			}
			wp_send_json_success( $this->source()->serve( $data ) );
		} catch ( \Throwable $e ) {
			if ( 'busy' === $e->getMessage() ) {
				wp_send_json_error( 'busy', 409 );
			}
			if ( isset( $hits ) ) {
				set_transient( $key, $hits + 1, 60 );
			}
			wp_send_json_error( 'denied', 403 );
		}
	}

	public function ajax(): void {
		if ( ! is_ssl() || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! Import::allowed() || ! check_ajax_referer( 'siteskiff_pair', 'nonce', false ) ) {
			wp_send_json_error( 'denied', 403 );
		}
		try {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			$input = wp_unslash( $_POST );
			$verb = $input['command'] ?? '';
			if ( 'status' === $verb ) {
				wp_send_json_success( $this->status() );
			}
			$owner = get_current_user_id();
			if ( in_array( $verb, array( 'issue', 'claim', 'approve', 'pull' ), true ) ) {
				$this->jobs->schedule( $owner );
			}
			if ( in_array( $verb, array( 'issue', 'approve', 'revoke' ), true ) ) {
				wp_send_json_success( $this->source()->manage( $owner, $verb, $input ) );
			}
			wp_send_json_success( $this->receiver()->run( $verb, $input ) );
		} catch ( \Throwable $e ) {
			$allowed = array( 'occupied', 'busy', 'package', 'address', 'transport', 'retry', 'blocked', 'pending', 'space', 'denied' );
			wp_send_json_error( in_array( $e->getMessage(), $allowed, true ) ? $e->getMessage() : 'unavailable', 400 );
		}
	}
}
