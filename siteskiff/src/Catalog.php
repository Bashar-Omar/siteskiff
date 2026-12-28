<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Catalog {
	public function items( bool $media = false ): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$items = array();
		foreach ( get_plugins() as $file => $info ) {
			$slug = str_contains( $file, '/' ) ? dirname( $file ) : $file;
			if ( isset( $items[ 'plugins/' . $slug ] ) ) {
				$items[ 'plugins/' . $slug ]['label'] .= ' + ' . $info['Name'];
				continue;
			}
			$this->append( $items, WP_PLUGIN_DIR, 'plugins', $slug, $info['Name'] );
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$this->append( $items, $theme->get_theme_root(), 'themes', (string) $slug, $theme->get( 'Name' ) );
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$parent = $theme->get_template();
			if ( $parent !== $slug && isset( $items[ 'themes/' . $slug ], $items[ 'themes/' . $parent ] ) ) {
				$items[ 'themes/' . $slug ]['parent'] = 'themes/' . $parent;
			}
		}
		if ( $media ) {
			$upload = wp_get_upload_dir();
			$root = realpath( $upload['basedir'] );
			if ( $root && ! is_link( $upload['basedir'] ) && $root !== realpath( ABSPATH ) && $root !== realpath( WP_CONTENT_DIR ) ) {
				foreach ( glob( $root . '/[0-9][0-9][0-9][0-9]/[0-1][0-9]', GLOB_ONLYDIR ) ?: array() as $path ) {
					if ( realpath( $path ) !== $path || (int) basename( $path ) < 1 || (int) basename( $path ) > 12 ) {
						continue;
					}
					$month = basename( dirname( $path ) ) . '/' . basename( $path );
					$items[ 'uploads/' . $month ] = array( 'path' => $path, 'label' => $month, 'type' => 'uploads' );
				}
			}
		}
		return $items;
	}

	private function append( array &$items, string $root, string $type, string $slug, string $label ): void {
		if ( ! preg_match( '/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D', $slug ) ) {
			return;
		}
		$path = $root . '/' . $slug;
		$real = realpath( $path );
		if ( false === $real || is_link( $path ) || dirname( $real ) !== realpath( $root ) ) {
			return;
		}
		$key           = $type . '/' . $slug;
		$items[ $key ] = array( 'path' => $real, 'label' => $label, 'type' => $type );
	}

	public function select( array $keys, bool $media = false ): array {
		$catalog = $this->items( $media );
		$chosen  = array();
		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) || ! isset( $catalog[ $key ] ) ) {
				throw new \InvalidArgumentException();
			}
			$chosen[ $key ] = $catalog[ $key ];
		}
		if ( ! $chosen ) {
			throw new \InvalidArgumentException();
		}
		return $chosen;
	}
}
