<?php
namespace SiteSkiff\Schedule;
defined( 'ABSPATH' ) || exit;

final class Admin {
	public function __construct( private Runner $runner ) {}

	public function save(): void {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! Runner::allowed() ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_schedule' );
		try {
			$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
			if ( isset( $_POST['pin'] ) || isset( $_POST['download'] ) ) {
				$this->runner->record( $kind, (string) ( $_POST['pin'] ?? $_POST['download'] ), isset( $_POST['pin'] ) );
				if ( ! isset( $_POST['pin'] ) ) {
					exit;
				}
			} else {
				$enabled = isset( $_POST['enabled'] );
				if ( $enabled && '1' !== ( $_POST['consent'] ?? '' ) ) {
					throw new \RuntimeException( 'consent' );
				}
				$this->runner->configure( $kind, (string) ( $_POST['time'] ?? '' ), (int) ( $_POST['day'] ?? -1 ), $enabled );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=siteskiff&view=schedules&updated=schedule#ss-schedules' ) );
			exit;
		} catch ( \Throwable ) {
			wp_die( 'Check private storage, consent, schedule and available copies.', '', array( 'response' => 400, 'back_link' => true ) );
		}
	}

	public function view(): void {
		if ( ! Runner::allowed() ) {
			return;
		}
		try {
			$schedules = array();
			foreach ( Runner::KINDS as $kind ) {
				$schedules[ $kind ] = $this->runner->status( $kind );
			}
		} catch ( \Throwable ) {
			echo '<p>Local schedule storage is unavailable or busy.</p>';
			return;
		}
		require dirname( __DIR__, 2 ) . '/schedule-view.php';
	}
}
