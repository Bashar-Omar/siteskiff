<?php
/** Run through WP-CLI on a fresh local, single-site fixture with external HTTP blocked. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL || 'ssk25dir' !== DB_NAME
	|| is_multisite() || ! current_user_can( 'install_plugins' ) || ! current_user_can( 'upload_files' ) ) {
	throw new RuntimeException( 'disposable_environment_required' );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$check = static function ( $ok, $reason ) {
	if ( ! $ok ) {
		throw new RuntimeException( $reason );
	}
};
$plugin = get_plugin_data( WP_PLUGIN_DIR . '/siteskiff/siteskiff.php', false, false );
$check( empty( $plugin['UpdateURI'] ) && ! class_exists( SiteSkiff\PluginDetails::class ), 'directory metadata' );
$catalog = new SiteSkiff\Catalog();
$jobs = new SiteSkiff\JobController( $catalog );
$admin = new SiteSkiff\Admin( $catalog, new SiteSkiff\Archive(), $jobs, new SiteSkiff\Database\Controller( $jobs ) );
$admin->register();
$links = apply_filters( 'plugin_action_links_siteskiff/siteskiff.php', array() );
$check( str_contains( $links[0] ?? '', 'page=siteskiff' ), 'missing plugin action' );
$check( array() === SiteSkiff\MediaInventory::page( 0, true ), 'requires empty media library' );
wp_upload_dir();
$ids = array();
try {
	for ( $i = 0; $i < SiteSkiff\MediaInventory::LIMIT + 2; ++$i ) {
		$id = wp_insert_attachment( array( 'post_title' => 'Media fixture ' . $i, 'post_status' => 'inherit' ), false, 0, true );
		$check( ! is_wp_error( $id ) && $id > 0, 'insert media fixture' );
		$ids[] = $id;
	}
	$last = end( $ids );
	wp_update_post( array( 'ID' => $last, 'post_status' => 'trash' ) );
	$page = SiteSkiff\FolderBrowser::media( 0 );
	$check( $page['missing'] === array_slice( $ids, 0, 150 ) && $page['next'] === $ids[149], 'page boundary' );
	$second = SiteSkiff\FolderBrowser::media( $page['next'] );
	$check( array( $ids[150] ) === $second['missing'] && null === $second['next'], 'cursor or trash policy' );
	$check( 2 === count( SiteSkiff\MediaInventory::page( $ids[149], true ) ), 'replica includes trash' );
	$key = '_wp_attached_file';
	add_post_meta( $last, $key, 'synthetic/' . wp_generate_uuid4() );
	$value = 'synthetic/' . wp_generate_uuid4();
	add_post_meta( $last, $key, $value );
	$check( $value === SiteSkiff\MediaInventory::page( $ids[150], true )[0]->relative_path, 'latest metadata' );
} finally {
	foreach ( $ids as $id ) {
		wp_delete_attachment( $id, true );
	}
}
$check( array() === SiteSkiff\MediaInventory::page( 0, true ), 'media cleanup' );
$dir = sys_get_temp_dir() . '/ssk-check-' . bin2hex( random_bytes( 12 ) );
$check( SiteSkiff\LocalFiles::directory( $dir ), 'private directory' );
try {
	$path = $dir . '/probe';
	$fp = SiteSkiff\Vault::open( $path, 'xb' );
	SiteSkiff\Vault::write( $fp, 'ok' );
	SiteSkiff\LocalFiles::close( $fp );
	$check( ! SiteSkiff\LocalFiles::removeEmpty( $dir ) && 'ok' === file_get_contents( $path ), 'no recursion' );
	$check( SiteSkiff\LocalFiles::remove( $path ), 'remove file' );
} finally {
	$check( SiteSkiff\LocalFiles::removeEmpty( $dir ), 'remove empty' );
}
echo "PASS metadata, launch link, 152 attachments, paging, trash, duplicate meta, private directory cleanup\n";
