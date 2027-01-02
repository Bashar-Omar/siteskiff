<?php
namespace SiteSkiff\Crypto;

use SiteSkiff\LocalFiles;

use SiteSkiff\JobController;
use SiteSkiff\Import\Controller;

defined( 'ABSPATH' ) || exit;

final class Download {
	public function __construct( private JobController $jobs ) {}

	public function send(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! is_ssl() || ! Controller::allowed() || ! extension_loaded( 'sodium' ) ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_seal' );
		\SiteSkiff\AdminRequest::private_response();
		try {
			if ( 'key' === sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) ) {
				$key = Envelope::generate();
				header( 'Content-Type: application/octet-stream' );
				header( 'Content-Disposition: attachment; filename="siteskiff-recovery.key"' );
				echo $key . "\n" . Envelope::recipient( $key ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Private key download.
				sodium_memzero( $key );
			} else {
				$recipient = sanitize_text_field( wp_unslash( $_POST['recipient'] ?? '' ) );
				$id = sanitize_key( wp_unslash( $_POST['package'] ?? '' ) );
				$this->jobs->engine()->download( $id, static function ( $fp, $length, $portable ) use ( $id, $recipient ) {
					if ( ! $portable ) {
						throw new \RuntimeException();
					}
					$out = fopen( 'php://output', 'wb' );
					header( 'Content-Type: application/octet-stream' );
					header( 'Content-Length: ' . ( 110 + $length + (int) ceil( $length / 1048576 ) * 21 ) );
					header( 'Content-Disposition: attachment; filename="siteskiff-' . $id . '.ssx"' );
					Envelope::seal( $fp, $out, $recipient );
					LocalFiles::close( $out );
				} );
			}
		} catch ( \Throwable ) {
			if ( ! headers_sent() ) {
				header_remove( 'Content-Length' );
				header_remove( 'Content-Disposition' );
				status_header( 400 );
			}
		}
		exit;
	}
}
