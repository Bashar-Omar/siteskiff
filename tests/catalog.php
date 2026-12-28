<?php
/** Narrow WordPress API doubles for dependency, folder and selection behavior. */
define( 'ABSPATH', sys_get_temp_dir() . '/ss-catalog-' . bin2hex( random_bytes( 8 ) ) . '/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'content' );
define( 'WP_PLUGIN_DIR', ABSPATH . 'plugins' );
require dirname( __DIR__ ) . '/siteskiff/src/Catalog.php';
function get_plugins() {
	return array( 'one/a.php' => array( 'Name' => 'A' ), 'one/b.php' => array( 'Name' => 'B' ) );
}
function wp_get_themes() {
	$theme = new class {
		public function get_template() { return 'parent'; }
		public function get_theme_root() { return ABSPATH . 'themes'; }
		public function get( $key ) { return 'Theme'; }
	};
	return array( 'parent' => $theme, 'child' => $theme );
}
function wp_get_upload_dir() { return array( 'basedir' => ABSPATH . 'media' ); }
$folders = array( 'wp-admin/includes', 'plugins/one', 'themes/parent', 'themes/child', 'media/2025/01', 'media/2025/02', 'media/2025/00' );
foreach ( $folders as $folder ) {
	mkdir( ABSPATH . $folder, 0700, true );
}
touch( ABSPATH . 'wp-admin/includes/plugin.php' );
register_shutdown_function( static function () {
	$all = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $all as $path ) {
		$path->isDir() ? rmdir( $path->getPathname() ) : unlink( $path->getPathname() );
	}
	rmdir( ABSPATH );
} );
$catalog = new SiteSkiff\Catalog();
$items = $catalog->items( true );
if ( 5 !== count( $items ) || 'themes/parent' !== $items['themes/child']['parent'] || 'A + B' !== $items['plugins/one']['label'] || ! isset( $items['uploads/2025/02'] ) ) {
	throw new RuntimeException( 'catalog' );
}
try {
	$catalog->select( array( 'uploads/2025/02' ) );
	throw new RuntimeException( 'Quick mode accepted media' );
} catch ( InvalidArgumentException $e ) {
	echo "PASS theme parent, shared folder and media catalog\n";
}
