<?php
use SiteSkiff\{Admin,Dashboard,Language};

defined( 'ABSPATH' ) || exit;
$siteskiff_arabic = Language::arabic();
$siteskiff_tr = static fn( $en, $ar ) => $siteskiff_arabic ? $ar : $en;
$siteskiff_pages = Admin::screens();
$siteskiff_active = in_array( $view, array( 'files', 'database' ), true ) ? 'backup' : $view;
$siteskiff_entry = __DIR__ . '/siteskiff.php';
$siteskiff_version = get_file_data( $siteskiff_entry, array( 'plugin' => 'Version' ) )['plugin'];
?>
<div class="wrap ss-lab" lang="<?php echo $siteskiff_arabic ? 'ar' : 'en'; ?>" dir="<?php echo $siteskiff_arabic ? 'rtl' : 'ltr'; ?>" id="ss" data-view="<?php echo esc_attr( $view ); ?>" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_job' ) ); ?>" data-ready="<?php echo esc_attr( $doctor['storage'] || ! empty( $doctor['busy'] ) ? '1' : '0' ); ?>">
<div class="ss-top">
	<h1><img width="39" height="27" alt="" src="<?php echo esc_url( plugins_url( 'assets/mark.svg', $siteskiff_entry ) ); ?>"> SiteSkiff <small dir="ltr"><?php echo esc_html( $siteskiff_version ); ?></small></h1>
	<div class="ss-options">
		<bdi><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></bdi>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="siteskiff_language">
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<?php wp_nonce_field( 'siteskiff_language' ); ?>
			<button name="language" lang="<?php echo $siteskiff_arabic ? 'en' : 'ar'; ?>" value="<?php echo $siteskiff_arabic ? 'en' : 'ar'; ?>"><span class="dashicons dashicons-translation" aria-hidden="true"></span><?php echo $siteskiff_arabic ? 'English' : 'العربية'; ?></button>
		</form>
	</div>
</div>
<button type="button" class="sk-switch" aria-controls="sk-navigation" aria-expanded="false" hidden><span><?php echo esc_html( $siteskiff_pages[ $siteskiff_active ] ); ?></span><span class="dashicons dashicons-menu" aria-hidden="true"></span></button>
<nav id="sk-navigation" class="ss-nav" aria-label="SiteSkiff">
	<?php foreach ( $siteskiff_pages as $siteskiff_key => $siteskiff_name ) : ?>
		<a href="<?php echo esc_url( Admin::url( $siteskiff_key ) ); ?>" <?php echo $siteskiff_active === $siteskiff_key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $siteskiff_name ); ?></a>
	<?php endforeach; ?>
</nav>
<div class="ss-work">
<?php
if ( 'backup' === $siteskiff_active && current_user_can( 'export' ) ) {
	echo '<nav class="ss-modes" aria-label="' . esc_attr( $siteskiff_pages['backup'] ) . '">';
	foreach ( array( 'backup' => 'Portable site', 'files' => 'File snapshots', 'database' => 'Database export' ) as $siteskiff_mode => $siteskiff_name ) {
		printf( '<a href="%s" %s>%s</a>', esc_url( Admin::url( $siteskiff_mode ) ), $view === $siteskiff_mode ? 'aria-current="page"' : '', esc_html( Language::text( $siteskiff_name ) ) );
	}
	echo '</nav>';
}
switch ( $view ) {
	case 'overview':
		$siteskiff_data = Dashboard::read( $this->jobs, $this->database, $doctor );
		require __DIR__ . '/overview-view.php';
		break;
	case 'backup':
		require __DIR__ . '/portable-view.php';
		// Both workflows share the same job controls and checkpoint.
		require __DIR__ . '/files-view.php';
		break;
	case 'files':
		require __DIR__ . '/files-view.php';
		break;
	case 'database':
		require __DIR__ . '/database-view.php';
		break;
	case 'transfer':
		require __DIR__ . '/peer-view.php';
		echo '<a class="ss-cross" href="' . esc_url( Admin::url( 'inbox' ) ) . '">' . esc_html( $siteskiff_tr( 'Open the import inbox', 'فتح صندوق الاستيراد' ) ) . '</a>';
		break;
	case 'inbox':
		require __DIR__ . '/import-view.php';
		break;
	case 'drive':
		require __DIR__ . '/cloud-view.php';
		break;
	case 'schedules':
		do_action( 'siteskiff_schedule_view' );
		break;
	case 'history':
		do_action( 'siteskiff_history_view' );
		break;
	case 'system':
		require __DIR__ . '/host-view.php';
		do_action( 'siteskiff_replica_panel' );
		break;
}
?>
</div>
</div>
