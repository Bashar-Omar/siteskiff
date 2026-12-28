<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

final class Command {
	public static function register(): void {
		foreach ( array( 'replica', 'content', 'orders', 'elementor' ) as $name ) {
			\WP_CLI::add_command( 'siteskiff ' . $name, static function ( $args, $options ) use ( $name ) {
				try {
					PrivateFile::authorize();
					PrivateFile::check( 1 === count( $args ) );
					$result = match ( $name ) {
						'replica' => Replica::run( $args[0], $options ),
						'content' => self::content( $args[0], $options ),
						'orders' => Commerce::run( $args[0], $options ),
						'elementor' => self::elementor( $args[0], $options ),
					};
					\WP_CLI::line( wp_json_encode( $result ) );
					if ( false === ( $result['ok'] ?? true ) ) {
						\WP_CLI::halt( 1 );
					}
				} catch ( \Throwable $error ) {
					$reason = $error instanceof \RuntimeException && preg_match( '/^[a-z_]{2,30}$/D', $error->getMessage() ) ? $error->getMessage() : 'unavailable';
					\WP_CLI::error( 'SiteSkiff stopped (' . $reason . '). Check the isolated lab and private inputs.' );
				}
			} );
		}
	}

	private static function content( string $op, array $options ): array {
		$file = $options['file'] ?? '';
		if ( 'export' === $op ) {
			$bundle = ( new Selection() )->export( $options );
			PrivateFile::write( $file, $bundle );
			return array( 'sites' => count( $bundle['sites'] ), 'posts' => array_sum( array_map( static fn( $s ) => count( $s['posts'] ), $bundle['sites'] ) ), 'masked' => $bundle['masked'] );
		}
		$bundle = PrivateFile::read( $file );
		$mapping = PrivateFile::read( $options['map'] ?? '' );
		if ( 'plan' === $op ) {
			return Drafts::plan( $bundle, $mapping );
		}
		PrivateFile::check( 'apply' === $op && isset( $options['trusted'], $options['offline'], $options['confirm'] ), 'confirmation' );
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'siteskiff_offline' ), PHP_INT_MAX );
		return ( new Drafts() )->apply( $bundle, $mapping, $options['confirm'] );
	}

	private static function elementor( string $op, array $options ): array {
		PrivateFile::check( 'rebuild' === $op && ! is_multisite() && isset( $options['offline'] ) && did_action( 'elementor/loaded' ), 'elementor' );
		$result = \WP_CLI::runcommand( 'elementor flush-css --regenerate', array(
			'launch' => false, 'return' => 'all', 'exit_error' => false,
		) );
		PrivateFile::check( 0 === $result->return_code, 'css' );
		return array( 'regenerated' => true );
	}
}
