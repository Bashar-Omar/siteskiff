<?php
// Run on a disposable single-site WordPress installation via wp eval-file.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'install_plugins' ) ) {
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

$entry = WP_PLUGIN_DIR . '/siteskiff/siteskiff.php';
$plugin = get_plugin_data( $entry, false, false );
$check = static function ( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}
};
SiteSkiff\PluginDetails::register( $entry );
$list = apply_filters( 'all_plugins', array( 'siteskiff/siteskiff.php' => $plugin, 'other.php' => array() ) );
$slug = $list['siteskiff/siteskiff.php']['slug'];
$details = plugins_api( 'plugin_information', array( 'slug' => $slug ) );
$check( $plugin['Version'] === $details->version && 'Bashar Omar' === $plugin['Author'], 'details' );
$check( ! empty( $details->external ) && empty( $details->download_link ), 'no simulated directory install' );
$check( empty( $list['other.php'] ), 'unrelated plugin data' );
$original = (object) array( 'name' => 'Example' );
$check( $original === apply_filters( 'plugins_api', $original, 'plugin_information', (object) array( 'slug' => 'other' ) ), 'unrelated details' );
foreach ( array_merge( array_keys( SiteSkiff\Admin::screens() ), array( 'files', 'database' ) ) as $view ) {
	$check( $view === SiteSkiff\Admin::screen( $view ), 'view ' . $view );
	$check( str_contains( SiteSkiff\Admin::url( $view ), 'admin.php?page=siteskiff&view=' . $view ), 'url' );
}
foreach ( array( null, array(), 'unlisted', '../inbox' ) as $bad ) {
	$check( 'overview' === SiteSkiff\Admin::screen( $bad ), 'unlisted route' );
}
wp_set_current_user( 0 );
$check( 'overview' === SiteSkiff\Admin::screen( 'drive' ) && 'overview' === SiteSkiff\Admin::screen( 'database' ), 'capabilities' );
echo "PASS admin routes, capabilities and plugin information\n";
