<?php
use SiteSkiff\{Admin,Dashboard,Language};

defined( 'ABSPATH' ) || exit;
$arabic = Language::arabic();
$tr = static fn( $en, $ar ) => $arabic ? $ar : $en;
$pages = Admin::screens();
$active = in_array( $view, array( 'files', 'database' ), true ) ? 'backup' : $view;
$entry = __DIR__ . '/siteskiff.php';
$version = get_file_data( $entry, array( 'plugin' => 'Version' ) )['plugin'];
?>
<div class="wrap ss-lab" lang="<?php echo $arabic ? 'ar' : 'en'; ?>" dir="<?php echo $arabic ? 'rtl' : 'ltr'; ?>" id="ss" data-view="<?php echo esc_attr( $view ); ?>" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_job' ) ); ?>" data-ready="<?php echo esc_attr( $doctor['storage'] || ! empty( $doctor['busy'] ) ? '1' : '0' ); ?>">
<div class="ss-top">
	<h1><img width="39" height="27" alt="" src="<?php echo esc_url( plugins_url( 'assets/mark.svg', $entry ) ); ?>"> SiteSkiff <small dir="ltr"><?php echo esc_html( $version ); ?></small></h1>
	<div class="ss-options">
		<bdi><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></bdi>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="siteskiff_language">
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<?php wp_nonce_field( 'siteskiff_language' ); ?>
			<button name="language" lang="<?php echo $arabic ? 'en' : 'ar'; ?>" value="<?php echo $arabic ? 'en' : 'ar'; ?>"><span class="dashicons dashicons-translation" aria-hidden="true"></span><?php echo $arabic ? 'English' : 'العربية'; ?></button>
		</form>
	</div>
</div>
<button type="button" class="sk-switch" aria-controls="sk-navigation" aria-expanded="false" hidden><span><?php echo esc_html( $pages[ $active ] ); ?></span><span class="dashicons dashicons-menu" aria-hidden="true"></span></button>
<nav id="sk-navigation" class="ss-nav" aria-label="SiteSkiff">
	<?php foreach ( $pages as $key => $name ) : ?>
		<a href="<?php echo esc_url( Admin::url( $key ) ); ?>" <?php echo $active === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $name ); ?></a>
	<?php endforeach; ?>
</nav>
<div class="ss-work">
<?php
if ( 'backup' === $active && current_user_can( 'export' ) ) {
	echo '<nav class="ss-modes" aria-label="' . esc_attr( $pages['backup'] ) . '">';
	foreach ( array( 'backup' => 'Portable site', 'files' => 'File snapshots', 'database' => 'Database export' ) as $mode => $name ) {
		printf( '<a href="%s" %s>%s</a>', esc_url( Admin::url( $mode ) ), $view === $mode ? 'aria-current="page"' : '', esc_html( Language::text( $name ) ) );
	}
	echo '</nav>';
}
switch ( $view ) {
	case 'overview':
		$data = Dashboard::read( $this->jobs, $this->database, $doctor );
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
		echo '<a class="ss-cross" href="' . esc_url( Admin::url( 'inbox' ) ) . '">' . esc_html( $tr( 'Open the import inbox', 'فتح صندوق الاستيراد' ) ) . '</a>';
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
