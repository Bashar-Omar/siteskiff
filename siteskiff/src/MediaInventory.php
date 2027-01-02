<?php
namespace SiteSkiff;
defined( 'ABSPATH' ) || exit;

/** One keyset page from the active blog. A replica also accounts for trashed media. */
final class MediaInventory {
	public const LIMIT = 150;

	public static function page( int $after, bool $include_trash = false ): array {
		global $wpdb;
		if ( $after < 0 ) {
			throw new \InvalidArgumentException();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A fresh keyset page includes missing metadata and the newest file reference without N+1 queries.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, (SELECT m.meta_value FROM %i m WHERE m.post_id=p.ID AND m.meta_key='_wp_attached_file' ORDER BY m.meta_id DESC LIMIT 1) AS relative_path
				FROM %i p WHERE p.post_type='attachment' AND (%d=1 OR p.post_status<>'trash') AND p.ID > %d ORDER BY p.ID LIMIT %d",
				$wpdb->postmeta, $wpdb->posts, (int) $include_trash, $after, self::LIMIT
			)
		);
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > self::LIMIT ) {
			throw new \RuntimeException( 'attachment_query' );
		}
		foreach ( $rows as $row ) {
			if ( (int) $row->ID <= $after ) {
				throw new \RuntimeException( 'attachment_query' );
			}
			$after = (int) $row->ID;
		}
		return $rows;
	}
}
