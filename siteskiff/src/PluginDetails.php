<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Use core's plugin row and accessible details dialog for the installed build. */
final class PluginDetails {
	private const SLUG = 'siteskiff-bashar-omar';

	public static function register( string $entry ): void {
		$file = plugin_basename( $entry );
		add_filter( 'all_plugins', static function ( $list ) use ( $file ) {
			if ( isset( $list[ $file ] ) ) {
				$list[ $file ]['slug'] = self::SLUG;
			}
			return $list;
		} );
		add_filter( 'plugin_action_links_' . $file, static function ( $links ) {
			if ( JobController::allowed() ) {
				array_unshift( $links, '<a href="' . esc_url( Admin::url() ) . '">' . esc_html( Language::arabic() ? 'فتح SiteSkiff' : 'Open SiteSkiff' ) . '</a>' );
			}
			return $links;
		} );
		add_filter( 'plugins_api', static function ( $result, $action, $args ) use ( $entry ) {
			if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) || ! current_user_can( 'install_plugins' ) ) {
				return $result;
			}
			$data = get_plugin_data( $entry, false, false );
			$ar = Language::arabic();
			$home = esc_url( $data['PluginURI'] );
			return (object) array(
				'name' => 'SiteSkiff', 'slug' => self::SLUG, 'version' => $data['Version'],
				'author' => '<a href="' . esc_url( $data['AuthorURI'] ) . '">' . esc_html( $data['Author'] ) . '</a>',
				'homepage' => $home, 'external' => true,
				'requires' => $data['RequiresWP'], 'requires_php' => $data['RequiresPHP'],
				'sections' => array(
					'description' => '<p>' . esc_html( $ar ? 'انسخ ملفات ووردبريس وجداول InnoDB وانقل الحزمة بين موقعين. التخزين المشفّر على Google Drive اختياري.' : $data['Description'] ) . '</p><p>' .
						( $ar ? 'إصدار تجريبي للمواقع المعزولة فقط. احتفظ بنسخة مستقلة. الاسترجاع عبر سطر الأوامر.' : 'Alpha for isolated test sites. Keep an independent backup. Applying a restore requires the command line.' ) .
						'</p><p><a href="' . $home . '/blob/main/docs/' . ( $ar ? 'arabic' : 'usage' ) . '.md">' . ( $ar ? 'دليل الاستخدام' : 'User guide' ) . '</a></p>',
					'changelog' => '<p><a href="' . $home . '/blob/main/CHANGELOG.md">' . ( $ar ? 'سجل الإصدارات' : 'Release history on GitHub' ) . '</a></p>',
				),
			);
		}, 10, 3 );
	}
}
