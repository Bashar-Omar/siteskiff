<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/MediaInventory.php';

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
		$upload = wp_get_upload_dir();
		$base = realpath( $upload['basedir'] );
		if ( ! $base || $after < 0 ) {
			throw new \InvalidArgumentException();
		}
		$rows = MediaInventory::page( $after );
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
		return array( 'checked' => count( $rows ), 'missing' => $missing, 'next' => MediaInventory::LIMIT === count( $rows ) ? $after : null );
	}
}
