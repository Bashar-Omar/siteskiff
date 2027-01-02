<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

final class Language {
	public static function arabic(): bool {
		$language = get_user_meta( get_current_user_id(), 'siteskiff_language', true );
		return 'ar' === $language || ( 'en' !== $language && str_starts_with( get_user_locale(), 'ar' ) );
	}

	public static function strings(): array {
		static $dictionary;
		return $dictionary ??= self::arabic() ? require dirname( __DIR__ ) . '/languages/ar.php' : array();
	}

	public static function text( string $label ): string {
		return self::strings()[ $label ] ?? $label;
	}

	public static function save(): void {
		if ( 'POST' !== \SiteSkiff\AdminRequest::method() || ! JobController::allowed() ) {
			wp_die( 'Denied', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteskiff_language' );
		$language = ( wp_unslash( $_POST ) )['language'] ?? '';
		if ( in_array( $language, array( 'ar', 'en' ), true ) ) {
			update_user_meta( get_current_user_id(), 'siteskiff_language', $language );
		}
		wp_safe_redirect( Admin::url( Admin::screen( sanitize_key( wp_unslash( $_POST['view'] ?? '' ) ) ) ) );
		exit;
	}
}
