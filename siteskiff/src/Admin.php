<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

final class Admin {
	public function __construct( private Catalog $catalog, private Archive $archive, private JobController $jobs, private Database\Controller $database ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_siteskiff_export', array( $this, 'download' ) );
	}

	private function allowed(): bool {
		return JobController::allowed();
	}

	public function menu(): void {
		if ( $this->allowed() ) {
			$hook = add_management_page( 'SiteSkiff', 'SiteSkiff', 'manage_options', 'siteskiff', array( $this, 'page' ) );
			add_action( 'load-' . $hook, static function () {
				$entry = dirname( __DIR__ ) . '/siteskiff.php';
				$version = get_file_data( $entry, array( 'plugin' => 'Version' ) )['plugin'];
				wp_enqueue_script( 'siteskiff-import', plugins_url( 'import.js', $entry ), array(), $version, true );
				if ( Language::arabic() ) {
					wp_add_inline_script( 'siteskiff-import', 'window.SiteSkiffStrings = ' . wp_json_encode( Language::strings(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
				}
				wp_enqueue_script( 'siteskiff-peer', plugins_url( 'peer.js', $entry ), array(), $version, true );
				wp_enqueue_script( 'siteskiff-cloud', plugins_url( 'cloud.js', $entry ), array(), $version, true );
				wp_enqueue_style( 'siteskiff', plugins_url( 'admin.css', $entry ), array(), $version );
				wp_enqueue_script( 'siteskiff', plugins_url( 'jobs.js', $entry ), array(), $version, true );
			} );
		}
	}

	public function page(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'Access denied.', 'siteskiff' ), '', array( 'response' => 403 ) );
		}
		$items = $this->catalog->items( true );
		$doctor = $this->jobs->doctor();
		if ( $doctor['storage'] ) {
			try {
				$this->jobs->engine()->expire( DAY_IN_SECONDS );
			} catch ( \Throwable $e ) {
				// An active worker may hold the lock. The UI retries on the next visit.
			}
		}
		try {
			$tables = $this->database->catalog();
		} catch ( \Throwable ) {
			$tables = array();
		}
		$ready = (bool) $this->archive->temp_root();
		require dirname( __DIR__ ) . '/view.php';
	}

	public function download(): void {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! $this->allowed() ) {
			wp_die( esc_html__( 'Access denied.', 'siteskiff' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_export' );
		$root = $this->archive->temp_root();
		try {
			$keys  = isset( $_POST['components'] ) && is_array( $_POST['components'] ) ? wp_unslash( $_POST['components'] ) : array();
			$items = $this->catalog->select( $keys );
			if ( ! $root || headers_sent() ) {
				throw new \RuntimeException();
			}
			$dir = $root . '/siteskiff-' . bin2hex( random_bytes( 16 ) );
			if ( ! mkdir( $dir, 0700 ) ) {
				throw new \RuntimeException();
			}
			$file = $dir . '/components.zip';
			register_shutdown_function( static function () use ( $file, $dir ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
				rmdir( $dir );
			} );
			$this->archive->build( $items, $file );
			if ( headers_sent() || ! is_readable( $file ) ) {
				throw new \RuntimeException();
			}
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="siteskiff-components.zip"' );
			readfile( $file );
			exit;
		} catch ( \InvalidArgumentException $e ) {
			wp_die( esc_html__( 'Choose a listed component and retry.', 'siteskiff' ), '', array( 'response' => 400, 'back_link' => true ) );
		} catch ( \Throwable $e ) {
			wp_die( esc_html__( 'Export stopped. Check ZIP support and temporary storage, or select fewer small items.', 'siteskiff' ), '', array( 'response' => 500, 'back_link' => true ) );
		}
	}
}
