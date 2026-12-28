<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Catalog {
	public function items(): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$items = array();
		foreach ( get_plugins() as $file => $info ) {
			$slug = str_contains( $file, '/' ) ? dirname( $file ) : $file;
			$this->append( $items, WP_PLUGIN_DIR, 'plugins', $slug, $info['Name'] );
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$this->append( $items, $theme->get_theme_root(), 'themes', (string) $slug, $theme->get( 'Name' ) );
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

	public function select( array $keys ): array {
		$catalog = $this->items();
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
