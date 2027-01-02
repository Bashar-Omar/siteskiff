<?php
namespace SiteSkiff\Schedule;
defined( 'ABSPATH' ) || exit;

final class Admin {
	public function __construct( private Runner $runner ) {}

	public function save(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! Runner::allowed() ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_schedule' );
		try {
			$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
			if ( isset( $_POST['pin'] ) || isset( $_POST['download'] ) ) {
				$id = sanitize_key( wp_unslash( $_POST['pin'] ?? $_POST['download'] ?? '' ) );
				if ( ! preg_match( '/^[a-f0-9]{24}$/D', $id ) ) {
					throw new \InvalidArgumentException();
				}
				$this->runner->record( $kind, $id, isset( $_POST['pin'] ) );
				if ( ! isset( $_POST['pin'] ) ) {
					exit;
				}
			} else {
				$form = wp_unslash( $_POST );
				$enabled = isset( $form['enabled'] );
				if ( $enabled && '1' !== ( $form['consent'] ?? null ) ) {
					throw new \RuntimeException( 'consent' );
				}
				$time = $form['time'] ?? '';
				$day = $form['day'] ?? '';
				if ( ! is_string( $time ) || ! is_string( $day ) || ! preg_match( '/^[0-7]$/D', $day ) ) {
					throw new \InvalidArgumentException();
				}
				$this->runner->configure( $kind, $time, (int) $day, $enabled );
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
