<?php
namespace SiteSkiff\Restore;
use SiteSkiff\{Database,Import,JobController};
defined( 'ABSPATH' ) || exit;

final class Command {
	public function __construct( private JobController $jobs, private Database\Controller $database ) {}

	public function __invoke( array $args, array $opts ): void {
		try {
			Tables::guard( defined( 'WP_CLI' ) && WP_CLI && Import\Controller::allowed(), 'denied' );
			Tables::guard( in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ), 'isolated_only' );
			Tables::guard( 1 === count( $args ) && in_array( $args[0], array( 'prepare', 'status', 'apply', 'rollback', 'cancel', 'release' ), true ), 'action' );
			add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
			add_filter( 'pre_http_request', static function ( $result, $request ) {
				if ( isset( $request['headers']['X-SiteSkiff-Probe'] ) ) {
					return $result;
				}
				return new \WP_Error( 'siteskiff_offline' );
			}, PHP_INT_MAX, 2 );
			$coordinator = new Coordinator( $this->jobs, $this->database->connection() );
			\WP_CLI::line( wp_json_encode( $coordinator->run( $args[0], $opts ) ) );
		} catch ( \Throwable $e ) {
			$reason = $e instanceof \RuntimeException && preg_match( '/^[a-z_]+$/D', $e->getMessage() ) ? $e->getMessage() : 'restore_failed';
			\WP_CLI::line( wp_json_encode( array( 'error' => $reason, 'next' => 'Keep writes stopped and check restore status.' ) ) );
			\WP_CLI::halt( 1 );
		}
	}
}
