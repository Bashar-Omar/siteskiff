<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

final class Admin {
	public function __construct( private Catalog $catalog, private Archive $archive, private JobController $jobs, private Database\Controller $database ) {}

	public function register(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/siteskiff.php' ), static function ( $links ) {
			if ( JobController::allowed() ) {
				array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html( Language::arabic() ? 'فتح SiteSkiff' : 'Open SiteSkiff' ) . '</a>' );
			}
			return $links;
		} );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_siteskiff_export', array( $this, 'download' ) );
	}

	private function allowed(): bool {
		return JobController::allowed();
	}

	public static function screens(): array {
		$ar = Language::arabic();
		$pages = array(
			'overview' => $ar ? 'نظرة عامة' : 'Overview',
			'backup' => $ar ? 'النسخ الاحتياطي' : 'Backups',
		);
		if ( Import\Controller::allowed() ) {
			$pages += array(
				'inbox' => $ar ? 'الاستيراد' : 'Import',
				'transfer' => $ar ? 'النقل' : 'Transfer',
				'drive' => 'Google Drive',
			);
		}
		if ( current_user_can( 'export' ) ) {
			$pages += array( 'schedules' => $ar ? 'الجدولة' : 'Schedules', 'history' => $ar ? 'السجل' : 'History' );
		}
		$pages['system'] = $ar ? 'التشخيص' : 'System';
		return $pages;
	}

	public static function screen( mixed $view ): string {
		if ( ! is_string( $view ) ) {
			return 'overview';
		}
		if ( current_user_can( 'export' ) && in_array( $view, array( 'files', 'database' ), true ) ) {
			return $view;
		}
		if ( 'backup' === $view && ! current_user_can( 'export' ) ) {
			return 'files';
		}
		return isset( self::screens()[ $view ] ) ? $view : 'overview';
	}

	public static function url( string $view = 'overview' ): string {
		return add_query_arg( 'view', self::screen( $view ), admin_url( 'admin.php?page=siteskiff' ) );
	}

	public function menu(): void {
		if ( ! $this->allowed() ) {
			return;
		}
		$hook = add_menu_page( 'SiteSkiff', 'SiteSkiff', 'manage_options', 'siteskiff', array( $this, 'page' ), 'dashicons-cloud-saved', 58 );
		add_action( 'load-' . $hook, static function () {
			$entry = dirname( __DIR__ ) . '/siteskiff.php';
			$version = get_file_data( $entry, array( 'plugin' => 'Version' ) )['plugin'];
			AdminRequest::private_response();
			$view = self::screen( AdminRequest::queryKey( 'view' ) );
			$scripts = array( 'backup' => 'jobs', 'files' => 'jobs', 'database' => 'jobs', 'inbox' => 'import', 'transfer' => 'peer', 'drive' => 'cloud' );
			wp_enqueue_style( 'siteskiff', plugins_url( 'admin.css', $entry ), array(), $version );
			wp_enqueue_script( 'siteskiff-workspace', plugins_url( 'workspace.js', $entry ), array(), $version, true );
			if ( isset( $scripts[ $view ] ) ) {
				$script = $scripts[ $view ];
				wp_enqueue_script( 'siteskiff-' . $script, plugins_url( $script . '.js', $entry ), array( 'siteskiff-workspace' ), $version, true );
				if ( Language::arabic() ) {
					wp_add_inline_script( 'siteskiff-' . $script, 'window.SiteSkiffStrings = ' . wp_json_encode( Language::strings(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
				}
			}
		} );
	}

	public function page(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'Access denied.', 'siteskiff' ), '', array( 'response' => 403 ) );
		}
		$view = self::screen( AdminRequest::queryKey( 'view' ) );
		$items = 'files' === $view ? $this->catalog->items( true ) : array();
		$doctor = $this->jobs->doctor();
		if ( $doctor['storage'] ) {
			try {
				$this->jobs->engine()->expire( DAY_IN_SECONDS );
			} catch ( \Throwable $e ) {
				// An active worker may hold the lock. The UI retries on the next visit.
			}
		}
		try {
			$tables = 'database' === $view ? $this->database->catalog() : array();
		} catch ( \Throwable ) {
			$tables = array();
		}
		$ready = 'files' === $view && (bool) $this->archive->temp_root();
		require dirname( __DIR__ ) . '/view.php';
	}

	public function download(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! $this->allowed() ) {
			wp_die( esc_html__( 'Access denied.', 'siteskiff' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_export' );
		$root = $this->archive->temp_root();
		try {
			$input = wp_unslash( $_POST );
			$keys = $input['components'] ?? null;
			if ( ! is_array( $keys ) || ! array_is_list( $keys ) || array_filter( $keys, 'is_string' ) !== $keys ) {
				throw new \InvalidArgumentException();
			}
			$items = $this->catalog->select( $keys );
			if ( ! $root || headers_sent() ) {
				throw new \RuntimeException();
			}
			$dir = $root . '/siteskiff-' . bin2hex( random_bytes( 16 ) );
			if ( ! LocalFiles::directory( $dir, 0700 ) ) {
				throw new \RuntimeException();
			}
			$file = $dir . '/components.zip';
			register_shutdown_function( static function () use ( $file, $dir ) {
				if ( is_file( $file ) ) {
					LocalFiles::remove( $file );
				}
				LocalFiles::removeEmpty( $dir );
			} );
			$this->archive->build( $items, $file );
			if ( headers_sent() || ! is_readable( $file ) ) {
				throw new \RuntimeException();
			}
			\SiteSkiff\AdminRequest::private_response();
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="siteskiff-components.zip"' );
			LocalFiles::send( $file );
			exit;
		} catch ( \InvalidArgumentException $e ) {
			wp_die( esc_html__( 'Choose a listed component and retry.', 'siteskiff' ), '', array( 'response' => 400, 'back_link' => true ) );
		} catch ( \Throwable $e ) {
			wp_die( esc_html__( 'Export stopped. Check ZIP support and temporary storage, or select fewer small items.', 'siteskiff' ), '', array( 'response' => 500, 'back_link' => true ) );
		}
	}
}
