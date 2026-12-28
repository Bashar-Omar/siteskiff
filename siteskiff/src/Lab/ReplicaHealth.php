<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

/** Run in the isolated clone. Return counts and blog IDs, never usernames, URLs or paths. */
final class ReplicaHealth {
	public static function inspect(): array {
		PrivateFile::check( defined( 'SSK_REPLICA_SITES' ) && is_array( SSK_REPLICA_SITES ) && 'local' === wp_get_environment_type()
			&& defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL
			&& str_starts_with( DB_NAME, 'ssk_clone_' ), 'replica_only' );
		$ids = is_multisite() ? array_map( 'intval', get_sites( array( 'number' => 101, 'fields' => 'ids' ) ) ) : array( 1 );
		PrivateFile::check( count( $ids ) === count( SSK_REPLICA_SITES ) && ! array_diff( $ids, array_keys( SSK_REPLICA_SITES ) ), 'site_count' );
		$results = array();
		$ok = true;
		foreach ( $ids as $id ) {
			if ( is_multisite() ) {
				switch_to_blog( $id );
			}
			try {
				$results[ $id ] = self::site( $id, rtrim( SSK_REPLICA_SITES[ $id ], '/' ) );
				$ok = $ok && $results[ $id ]['ok'];
			} finally {
				if ( is_multisite() ) {
					restore_current_blog();
				}
			}
		}
		return array( 'ok' => $ok, 'sites' => $results );
	}

	private static function site( int $id, string $url ): array {
		global $wpdb;
		$route = ReplicaMap::destination( $url );
		$blog = is_multisite() ? get_site( $id ) : null;
		$addresses = get_option( 'home' ) === $url && get_option( 'siteurl' ) === $url
			&& ( ! is_multisite() || ( $blog && $blog->domain === $route['domain'] && $blog->path === $route['path'] ) );
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$missing = 0;
		foreach ( array_unique( $plugins ) as $plugin ) {
			if ( validate_file( $plugin ) || ! is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
				++$missing;
			}
		}
		$theme = wp_get_theme();
		$theme_ok = $theme->exists() && ! $theme->errors();
		$admins = count( get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) ) ) > 0;
		$attachments = $broken = $last = 0;
		$root = realpath( wp_get_upload_dir()['basedir'] );
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND ID>%d ORDER BY ID LIMIT 200", $last ) );
			PrivateFile::check( ! $wpdb->last_error, 'attachment_query' );
			foreach ( $ids as $attachment ) {
				$last = (int) $attachment;
				++$attachments;
				$file = get_attached_file( $last, true );
				$path = $file && ! wp_is_stream( $file ) ? realpath( $file ) : false;
				if ( ! $root || ! $path || ! str_starts_with( $path, $root . '/' ) || ! is_file( $path ) ) {
					++$broken;
				}
			}
			wp_cache_flush_runtime();
		} while ( 200 === count( $ids ) );
		return array(
			'ok' => $addresses && $theme_ok && $admins && ! $missing && ! $broken,
			'routes' => $addresses, 'theme' => $theme_ok, 'administrator' => $admins,
			'missing_plugins' => $missing, 'attachments' => $attachments, 'missing_attachments' => $broken,
		);
	}
}
