<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Browsing uses expiring opaque IDs. Every lookup is resolved against the current catalog. */
final class FolderBrowser {
	public function __construct( private Catalog $catalog ) {}

	private function key( string $token ): string {
		return 'ssk_folder_' . get_current_user_id() . '_' . $token;
	}

	private function resolve( string $token ): array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			throw new \InvalidArgumentException();
		}
		$entry = get_transient( $this->key( $token ) );
		if ( ! is_array( $entry ) ) {
			throw new \InvalidArgumentException();
		}
		[ $key, $parts ] = $entry;
		$items = $this->catalog->select( array( $key ), true );
		$path = $items[ $key ]['path'];
		foreach ( $parts as $leaf ) {
			$path .= DIRECTORY_SEPARATOR . $leaf;
			if ( strpbrk( $leaf, '/\\' ) || Inventory::exclusion( $path, $leaf ) || ! is_dir( $path ) || realpath( $path ) !== $path ) {
				throw new \InvalidArgumentException();
			}
		}
		return array( $key, $parts, $path );
	}

	public function select( string $token ): array {
		[ $key, $parts, $path ] = $this->resolve( $token );
		return array( $key . '/' . implode( '/', $parts ) => array( 'path' => $path ) );
	}

	public function children( string $root, string $token, int $offset ): array {
		if ( '' === $token ) {
			$items = $this->catalog->select( array( $root ), true );
			$parts = array();
			$path = $items[ $root ]['path'];
		} else {
			[ $root, $parts, $path ] = $this->resolve( $token );
		}
		if ( $offset < 0 || ! is_dir( $path ) || count( $parts ) >= 120 ) {
			throw new \InvalidArgumentException();
		}
		$entries = array();
		$dir = new \FilesystemIterator( $path, \FilesystemIterator::SKIP_DOTS );
		$position = 0;
		$next = null;
		foreach ( $dir as $file ) {
			if ( $position++ < $offset ) {
				continue;
			}
			if ( count( $entries ) >= 50 || $position > $offset + 1000 ) {
				$next = $position - 1;
				break;
			}
			$name = $file->getFilename();
			if ( $file->isLink() || ! $file->isDir() || Inventory::exclusion( $file->getPathname(), $name ) ) {
				continue;
			}
			$id = substr( hash_hmac( 'sha256', $file->getPathname(), wp_salt( 'nonce' ) ), 0, 32 );
			set_transient( $this->key( $id ), array( $root, array_merge( $parts, array( $name ) ) ), HOUR_IN_SECONDS );
			$entries[] = array( 'label' => $name, 'id' => $id );
		}
		return array( 'label' => implode( '/', array_merge( array( $root ), $parts ) ), 'children' => $entries, 'next' => $next );
	}

	public static function media( int $after ): array {
		global $wpdb;
		$upload = wp_get_upload_dir();
		$base = realpath( $upload['basedir'] );
		if ( ! $base || $after < 0 ) {
			throw new \InvalidArgumentException();
		}
		// Inventory uses a fresh keyset page, including attachment IDs with no path.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, (SELECT m.meta_value FROM %i m WHERE m.post_id=p.ID AND m.meta_key='_wp_attached_file' ORDER BY m.meta_id DESC LIMIT 1) AS relative_path
				FROM %i p WHERE p.post_type='attachment' AND p.post_status<>'trash' AND p.ID > %d ORDER BY p.ID LIMIT 150",
				$wpdb->postmeta, $wpdb->posts, $after
			)
		);
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			throw new \RuntimeException( 'io' );
		}
		$missing = array();
		foreach ( $rows as $row ) {
			$after = (int) $row->ID;
			$name = (string) $row->relative_path;
			$path = $base . DIRECTORY_SEPARATOR . $name;
			if ( ! $name || str_contains( $name, "\0" ) || str_contains( $name, '..' ) || strpbrk( $name, ':\\' ) ||
				realpath( $path ) !== $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				$missing[] = $after;
			}
		}
		return array( 'checked' => count( $rows ), 'missing' => $missing, 'next' => 150 === count( $rows ) ? $after : null );
	}
}
