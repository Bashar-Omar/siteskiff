<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Read-only inventory. The JSON map is generated entirely by the operator's browser. */
final class ReplicaPanel {
	public static function register(): void {
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', static function () {
				if ( self::allowed() ) {
					$hook = add_submenu_page( 'settings.php', 'SiteSkiff', 'SiteSkiff', 'manage_network', 'siteskiff-routes', array( self::class, 'page' ) );
					add_action( 'load-' . $hook, array( self::class, 'assets' ) );
				}
			} );
			return;
		}
		add_action( 'load-toplevel_page_siteskiff', array( self::class, 'assets' ) );
		add_action( 'siteskiff_replica_panel', array( self::class, 'render' ) );
	}

	private static function allowed(): bool {
		return is_multisite() ?
			is_network_admin() && is_main_network() && is_main_site() && is_super_admin() &&
			current_user_can( 'manage_network' ) && current_user_can( 'manage_sites' ) && is_plugin_active_for_network( 'siteskiff/siteskiff.php' )
			: JobController::allowed();
	}

	public static function assets(): void {
		if ( self::allowed() ) {
			$entry = dirname( __DIR__ ) . '/siteskiff.php';
			$version = get_file_data( $entry, array( 'plugin' => 'Version' ) )['plugin'];
			wp_enqueue_style( 'siteskiff-routes', plugins_url( 'routes.css', $entry ), array(), $version );
			wp_enqueue_script( 'siteskiff-routes', plugins_url( 'routes.js', $entry ), array(), $version, true );
		}
	}

	public static function page(): void {
		if ( ! self::allowed() ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>SiteSkiff</h1>';
		self::render();
		echo '</div>';
	}

	public static function render(): void {
		if ( ! self::allowed() ) {
			return;
		}
		$arabic = Language::arabic();
		$main = is_multisite() ? (int) get_main_site_id() : 1;
		$origins = array();
		if ( is_multisite() ) {
			$sites = get_sites( array( 'number' => 101, 'orderby' => 'id', 'order' => 'ASC' ) );
			foreach ( $sites as $site ) {
				$origins[ (int) $site->blog_id ] = $site->domain . $site->path;
			}
		} else {
			$origins[1] = home_url();
		}
		$eligible = isset( $origins[ $main ] ) && count( $origins ) <= 100 && preg_match( '/^127\.0\.0\.1(?::\d{1,5})?$/D', DB_HOST )
			&& ( ! is_multisite() || 1 === (int) get_networks( array( 'count' => true ) ) );
		require dirname( __DIR__ ) . '/routes-view.php';
	}
}
