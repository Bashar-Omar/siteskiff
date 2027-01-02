<?php
namespace SiteSkiff\Database;

use SiteSkiff\LocalFiles;
use SiteSkiff\{JobController,Vault};

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/Connection.php';

final class Controller {
	public function __construct( private JobController $jobs ) {}

	public function connection(): \mysqli {
		global $wpdb;
		if ( ! JobController::allowed() || ! current_user_can( 'export' ) || ! extension_loaded( 'mysqli' ) ||
			! ( $wpdb->dbh instanceof \mysqli ) || file_exists( WP_CONTENT_DIR . '/db.php' ) ) {
			throw new \RuntimeException( 'unsupported_database' );
		}
		$parts = $wpdb->parse_db_host( DB_HOST );
		if ( ! $parts ) {
			throw new \RuntimeException( 'unsupported_database' );
		}
		[ $host, $port, $socket, $ipv6 ] = $parts;
		$flags = defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0;
		$host = $ipv6 && extension_loaded( 'mysqlnd' ) ? "[$host]" : $host;
		return Connection::open( $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket, $flags );
	}

	private function connect(): Capture {
		global $wpdb;
		return new Capture( $this->connection(), $wpdb->prefix );
	}

	public function capture( array $tables, $fp ): array {
		return $this->connect()->export( $tables, $fp );
	}

	public function catalog(): array {
		return $this->connect()->catalog();
	}

	/** The unencrypted staging file is private, short-lived and never addressable by URL. */
	public function send( array $tables ): void {
		if ( ! JobController::allowed() || ! current_user_can( 'export' ) ) {
			throw new \RuntimeException( 'denied' );
		}
		$this->jobs->schedule( get_current_user_id() );
		$this->jobs->vault()->locked( function ( $dir ) use ( $tables ) {
			$path = $dir . '/database.pending';
			$fp = Vault::open( $path, 'w+b' );
			try {
				$this->capture( $tables, $fp );
				$length = ftell( $fp );
				if ( ! $length || ! rewind( $fp ) ) {
					throw new \RuntimeException( 'io' );
				}
				if ( 'cli' !== PHP_SAPI ) {
					if ( headers_sent() ) {
						throw new \RuntimeException( 'io' );
					}
					\SiteSkiff\AdminRequest::private_response();
					header( 'Content-Type: application/octet-stream' );
					header( 'Content-Length: ' . $length );
					header( 'Content-Disposition: attachment; filename="siteskiff-' . gmdate( 'Ymd-His' ) . '.ssdb"' );
				}
				if ( fpassthru( $fp ) !== $length ) {
					throw new \RuntimeException( 'io' );
				}
			} finally {
				LocalFiles::close( $fp );
				LocalFiles::remove( $path );
			}
		} );
	}

	public function download(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! JobController::allowed() || ! current_user_can( 'export' ) ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_database' );
		try {
			$input = wp_unslash( $_POST );
			if ( '1' !== ( $input['private_backup'] ?? null ) ) {
				throw new \InvalidArgumentException();
			}
			$selected = $input['selected_tables'] ?? '';
			if ( ! is_string( $selected ) || strlen( $selected ) > 1048576 ) {
				throw new \InvalidArgumentException();
			}
			$tables = json_decode( $selected, true, 3, JSON_THROW_ON_ERROR );
			if ( ! is_array( $tables ) || ! array_is_list( $tables ) || array_filter( $tables, 'is_string' ) !== $tables ) {
				throw new \InvalidArgumentException();
			}
			$this->send( $tables );
		} catch ( \InvalidArgumentException | \JsonException $error ) {
			wp_die( 'Select eligible InnoDB tables and acknowledge private data.', '', array( 'response' => 400, 'back_link' => true ) );
		} catch ( \Throwable $error ) {
			if ( ! headers_sent() ) {
				$message = match ( $error->getMessage() ) {
					'busy' => 'Another export is active. Retry when it finishes.',
					'row_too_large' => 'A record exceeds this format’s size limit. No snapshot published.',
					default => 'Database export interrupted. Check your database, storage, PHP limits and schema before retrying.',
				};
				wp_die( esc_html( $message ), '', array( 'response' => 500, 'back_link' => true ) );
			}
		}
		exit;
	}
}
