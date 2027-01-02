<?php
namespace SiteSkiff\History;

use SiteSkiff\LocalFiles;

use SiteSkiff\{JobController,Vault};

defined( 'ABSPATH' ) || exit;

final class Controller {
	public const DRILL = 'siteskiff_history_drill';

	public function __construct( private JobController $jobs, private UpdateGuard $updates ) {}

	public static function authorize(): void {
		if ( ! JobController::allowed() || ! current_user_can( 'export' ) ) {
			throw new \RuntimeException( 'denied' );
		}
	}

	private function chain(): Chain {
		self::authorize();
		return new Chain( $this->jobs->vault( null, 'history' ) );
	}

	public function scheduled( string $kind, string $id, array $receipt ): void {
		$owner = get_current_user_id();
		if ( 'files' !== $kind || ! get_user_meta( $owner, 'siteskiff_history_auto', true ) ) {
			return;
		}
		try {
			$chain = $this->chain();
			$head = $chain->status()['points'][0]['id'] ?? '';
			$dir = $this->jobs->vault( null, 'schedule-files' )->directory();
			$file = Vault::open( "$dir/$id.bin", 'rb' );
			try {
				if ( hash_file( 'sha256', "$dir/$id.bin" ) !== $receipt['hash'] ) {
					throw new \RuntimeException();
				}
				$chain->add( $file, $head );
			} finally {
				LocalFiles::close( $file );
			}
			delete_user_meta( $owner, 'siteskiff_history_failed' );
		} catch ( \Throwable ) {
			update_user_meta( $owner, 'siteskiff_history_failed', time() );
		}
	}

	public function cron( int $owner ): void {
		if ( $owner < 1 || ! UpdateGuard::isolated() || ! ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return;
		}
		$previous = get_current_user_id();
		try {
			wp_set_current_user( $owner );
			if ( get_user_meta( $owner, 'siteskiff_drill', true ) ) {
				$chain = $this->chain();
				$point = $chain->status()['points'][0] ?? null;
				if ( $point ) {
					$chain->recover( $point['id'] );
				}
			}
		} catch ( \Throwable ) {
			// A failed reconstruction is journaled in the private chain.
		} finally {
			wp_set_current_user( $previous );
		}
	}

	public function status(): array {
		$summary = $this->chain()->status();
		return array( 'generations' => count( $summary['points'] ), 'drill' => $summary['drill'], 'next' => wp_next_scheduled( self::DRILL, array( get_current_user_id() ) ) );
	}

	public function save(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! JobController::allowed() || ! current_user_can( 'export' ) ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_history' );
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$id = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
		$owner = get_current_user_id();
		try {
			$chain = $this->chain();
			if ( 'settings' === $op ) {
				$drill = UpdateGuard::isolated() && isset( $_POST['drill'] );
				wp_clear_scheduled_hook( self::DRILL, array( $owner ) );
				if ( $drill && ! wp_schedule_event( time() + 300, 'weekly', self::DRILL, array( $owner ) ) ) {
					throw new \RuntimeException( 'schedule' );
				}
				update_user_meta( $owner, 'siteskiff_drill', $drill );
				update_user_meta( $owner, 'siteskiff_history_auto', isset( $_POST['auto'] ) );
				update_user_meta( $owner, 'siteskiff_update_guard', UpdateGuard::isolated() && isset( $_POST['guard'] ) );
			} elseif ( 'add' === $op ) {
				$head = sanitize_key( wp_unslash( $_POST['head'] ?? '' ) );
				$base = isset( $_POST['base'] );
				$this->jobs->engine()->download( $id, static function ( $file, $length, $portable ) use ( $chain, $head, $base ) {
					if ( $portable ) {
						throw new \RuntimeException();
					}
					$chain->add( $file, $head, $base );
				} );
			} elseif ( 'download' === $op ) {
				$chain->recover( $id, static function ( $fp, $point ) {
					\SiteSkiff\AdminRequest::private_response();
					header( 'Content-Type: application/octet-stream' );
					header( 'Content-Length: ' . $point['size'] );
					header( 'Content-Disposition: attachment; filename="history-' . $point['id'] . '.ssk"' );
					fpassthru( $fp );
				} );
				exit;
			} elseif ( 'drill' === $op && UpdateGuard::isolated() ) {
				$chain->recover( $id );
			} elseif ( 'prune' === $op && isset( $_POST['confirm'] ) ) {
				$chain->prune( $id );
			} elseif ( in_array( $op, array( 'component', 'probe' ), true ) || ( 'release' === $op && isset( $_POST['confirm'] ) ) ) {
				$this->updates->run( $op, $id );
				if ( 'component' === $op ) {
					exit;
				}
			} else {
				throw new \RuntimeException();
			}
			wp_safe_redirect( admin_url( 'admin.php?page=siteskiff&view=history&history=saved#ss-history' ) );
			exit;
		} catch ( \Throwable ) {
			wp_die( 'Request stopped. Check snapshot selection, dependencies, confirmation, probe results and free space.', '', array( 'response' => 409, 'back_link' => true ) );
		}
	}

	public function view(): void {
		if ( ! current_user_can( 'export' ) || ! JobController::allowed() ) {
			return;
		}
		try {
			$owner = get_current_user_id();
			$history = $this->chain()->status();
			$copies = $this->updates->copies();
			$job = $this->jobs->engine()->command( 'status' );
			$isolated = UpdateGuard::isolated();
			require dirname( __DIR__, 2 ) . '/history-view.php';
		} catch ( \Throwable ) {
			echo '<p>Private history unavailable. Refresh after active jobs finish.</p>';
		}
	}
}
