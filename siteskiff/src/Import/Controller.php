<?php
namespace SiteSkiff\Import;

use SiteSkiff\LocalFiles;
use SiteSkiff\JobController;
use SiteSkiff\Vault;

defined( 'ABSPATH' ) || exit;

final class Controller {
	public function __construct( private JobController $jobs ) {}

	public static function allowed(): bool {
		return JobController::allowed() && current_user_can( 'import' ) && current_user_can( 'export' );
	}

	public static function target(): array {
		global $wpdb, $wp_version;
		return array( 'home' => home_url(), 'siteurl' => site_url(), 'prefix' => $wpdb->prefix, 'wordpress' => $wp_version );
	}

	public function ajax(): void {
		$data = '';
		$input = \SiteSkiff\AdminRequest::verify( 'siteskiff_import', 'token', self::allowed(), $data );
		try {
			$command = $input['command'];
			if ( 'unlock' === $command ) {
				Streams::check( is_ssl() && extension_loaded( 'sodium' ) && is_string( $input['key'] ?? null ) && strlen( $input['key'] ) <= 256 );
			}
			$input['limit'] = Inbox::upload_limit( wp_max_upload_size() );
			if ( 'begin' === $command ) {
				$this->jobs->schedule( get_current_user_id() );
			}
			$vault = $this->jobs->vault( null, 'inbox' );
			$inbox = new Inbox( $vault, new Inspector() );
			if ( 'local' === $command ) {
				$this->jobs->schedule( get_current_user_id() );
				$this->jobs->engine()->download( (string) ( $input['source'] ?? '' ), static function ( $source, $size, $portable ) use ( $vault ) {
					Streams::check( $portable );
					$vault->locked( static function ( $dir, $prior ) use ( $source, $size ) {
						if ( $prior ) {
							throw new \RuntimeException( 'stale' );
						}
						Streams::check( function_exists( 'disk_free_space' ) && disk_free_space( $dir ) > 2.2 * $size + 16777216 );
						$out = Vault::open( $dir . '/incoming.bin', 'wb' );
						try {
							Streams::check( stream_copy_to_stream( $source, $out ) === $size );
							Vault::sync( $out );
						} finally {
							LocalFiles::close( $out );
						}
						Vault::checkpoint( $dir, array(
							'version' => 1, 'phase' => 'uploaded', 'revision' => 0, 'id' => bin2hex( random_bytes( 16 ) ),
							'size' => $size, 'received' => $size,
						) );
					} );
				} );
				$command = 'status';
			}
			if ( 'status' === $command ) {
				$status = $inbox->run( 'status', array(), self::target() );
				if ( 'empty' === $status['phase'] ) {
					$job = $this->jobs->engine()->command( 'status' );
					if ( 'ready' === $job['phase'] && ! empty( $job['portable'] ) ) {
						$status['local'] = $job['id'];
					}
				}
				wp_send_json_success( $status );
			}
			wp_send_json_success( $inbox->run( $command, $input, self::target(), $data ) );
		} catch ( \Throwable $e ) {
			$error = in_array( $e->getMessage(), array( 'busy', 'space', 'stale', 'storage' ), true ) ? $e->getMessage() : ( 'unlock' === ( $command ?? '' ) ? 'unlock' : 'failed' );
			wp_send_json_error( $error, in_array( $error, array( 'busy', 'stale' ), true ) ? 409 : 400 );
		}
	}
}
