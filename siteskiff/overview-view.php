<?php
use SiteSkiff\Admin;

defined( 'ABSPATH' ) || exit;
$siteskiff_passed = count( array_filter( array_column( $siteskiff_data['checks'], 'passed' ) ) );
$siteskiff_total = count( $siteskiff_data['checks'] );
$siteskiff_job = $siteskiff_data['job'];
$siteskiff_current = $siteskiff_job && 'idle' !== $siteskiff_job['phase'];
$siteskiff_done = $siteskiff_current && 'ready' === $siteskiff_job['phase'];
$siteskiff_tasks = array(
	'files' => array( 'media-document', $siteskiff_tr( 'Files', 'الملفات' ) ),
	'database' => array( 'database', $siteskiff_tr( 'Database', 'قاعدة البيانات' ) ),
	'inbox' => array( 'upload', $siteskiff_tr( 'Import', 'استيراد' ) ),
	'transfer' => array( 'randomize', $siteskiff_tr( 'Transfer', 'نقل الموقع' ) ),
);
$siteskiff_cloud = $siteskiff_data['cloud'];
$siteskiff_local = $siteskiff_data['events'];
$siteskiff_drive_status = ! empty( $siteskiff_cloud['error'] ) ? $siteskiff_tr( 'Needs attention', 'يتطلب مراجعة' ) :
	( ! empty( $siteskiff_cloud['connected'] ) ? $siteskiff_tr( 'Connected', 'متصل' ) : $siteskiff_tr( 'Connect', 'ربط الحساب' ) );
?>
<div class="sk-grid">
	<div class="sk-cover">
		<h2><?php echo $siteskiff_current ? ( $siteskiff_done ? esc_html( $siteskiff_tr( 'Backup ready', 'نسختك جاهزة' ) ) : esc_html( $siteskiff_tr( 'Backup in progress', 'نسخة قيد التجهيز' ) ) ) : esc_html( $siteskiff_tr( 'Back up your site', 'انسخ موقعك' ) ); ?></h2>
		<p><?php
		if ( $siteskiff_current ) {
			echo ! empty( $siteskiff_job['error'] ) ? esc_html( $siteskiff_tr( 'Review the stopped job before starting again.', 'راجع المهمة المتوقفة قبل البدء من جديد.' ) ) :
				( ! empty( $siteskiff_job['portable'] ) ? esc_html( $siteskiff_tr( 'Portable site package', 'حزمة الموقع' ) ) : esc_html( $siteskiff_tr( 'File snapshot', 'نسخة ملفات' ) ) );
		} else {
			echo current_user_can( 'export' ) ? esc_html( $siteskiff_tr( 'Keep files and database tables together in one portable package.', 'اجمع ملفات الموقع وجداول قاعدة البيانات في حزمة واحدة.' ) ) : esc_html( $siteskiff_tr( 'Choose local files for a snapshot.', 'اختر ملفات محلية للنسخ.' ) );
		}
		?></p>
		<a href="<?php echo esc_url( Admin::url( $siteskiff_current && empty( $siteskiff_job['portable'] ) ? 'files' : 'backup' ) ); ?>"><span class="dashicons dashicons-<?php echo $siteskiff_current ? 'portfolio' : 'plus-alt2'; ?>" aria-hidden="true"></span><?php echo $siteskiff_current ? esc_html( $siteskiff_tr( 'Open backup', 'فتح النسخة' ) ) : esc_html( $siteskiff_tr( 'New backup', 'نسخة جديدة' ) ); ?></a>
	</div>
	<a href="<?php echo esc_url( Admin::url( 'system' ) ); ?>" class="sk-panel sk-health">
		<h2><?php echo esc_html( $siteskiff_tr( 'Host checks', 'فحص الاستضافة' ) ); ?></h2>
		<div class="sk-meter" style="--ratio:<?php echo (int) round( 100 * $siteskiff_passed / $siteskiff_total ); ?>%"><b dir="ltr"><?php echo (int) $siteskiff_passed; ?><small> / <?php echo (int) $siteskiff_total; ?></small></b></div>
		<span><?php echo esc_html( $siteskiff_tr( 'Review requirements', 'مراجعة المتطلبات' ) ); ?></span>
	</a>
	<div class="sk-tools"><h2><?php echo esc_html( $siteskiff_tr( 'Quick actions', 'وصول سريع' ) ); ?></h2>
	<div class="sk-actions">
	<?php foreach ( $siteskiff_tasks as $siteskiff_key => list( $siteskiff_icon, $siteskiff_label ) ) : ?>
		<?php if ( Admin::screen( $siteskiff_key ) === $siteskiff_key ) : ?>
		<a class="sk-<?php echo esc_attr( $siteskiff_key ); ?>" href="<?php echo esc_url( Admin::url( $siteskiff_key ) ); ?>"><span aria-hidden="true" class="dashicons dashicons-<?php echo esc_attr( $siteskiff_icon ); ?>"></span><?php echo esc_html( $siteskiff_label ); ?></a>
		<?php endif; ?>
	<?php endforeach; ?>
	</div></div>
	<div class="sk-panel sk-storage">
		<h2><?php echo esc_html( $siteskiff_tr( 'Storage & delivery', 'التخزين والإرسال' ) ); ?></h2>
		<a href="<?php echo esc_url( Admin::url( 'system' ) ); ?>"><span><?php echo esc_html( $siteskiff_tr( 'Free on host', 'المتاح على الخادم' ) ); ?></span><bdi><?php echo null === $doctor['free'] ? '—' : esc_html( size_format( $doctor['free'], 1 ) ); ?></bdi></a>
		<?php if ( isset( $siteskiff_pages['drive'] ) ) : ?>
		<a href="<?php echo esc_url( Admin::url( 'drive' ) ); ?>"><span>Google Drive</span><b><?php echo in_array( 'drive', $siteskiff_data['issues'], true ) ? esc_html( $siteskiff_tr( 'Check settings', 'راجع الإعدادات' ) ) : esc_html( $siteskiff_drive_status ); ?></b></a>
		<?php if ( ! empty( $siteskiff_cloud['pending'] ) ) : ?><p><?php echo esc_html( $siteskiff_tr( 'In queue', 'قيد الانتظار' ) ) . ' ' . (int) $siteskiff_cloud['pending']; ?></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( isset( $siteskiff_pages['schedules'] ) ) : ?>
		<a href="<?php echo esc_url( Admin::url( 'schedules' ) ); ?>"><span><?php echo esc_html( $siteskiff_tr( 'Next backup', 'النسخة القادمة' ) ); ?></span><b><?php echo in_array( 'schedules', $siteskiff_data['issues'], true ) ? esc_html( $siteskiff_tr( 'Review', 'مراجعة' ) ) : ( $siteskiff_data['next'] ? esc_html( wp_date( 'd M · H:i', min( $siteskiff_data['next'] ) ) ) : esc_html( $siteskiff_tr( 'Set schedule', 'ضبط الموعد' ) ) ); ?></b></a>
		<?php endif; ?>
	</div>
	<?php if ( isset( $siteskiff_pages['schedules'] ) ) : ?>
	<div class="sk-panel sk-activity">
		<div class="sk-line"><h2><?php echo esc_html( $siteskiff_tr( 'Scheduled backups', 'النسخ المجدولة' ) ); ?></h2><a href="<?php echo esc_url( Admin::url( 'schedules' ) ); ?>"><?php echo esc_html( $siteskiff_tr( 'Manage', 'إدارة' ) ); ?></a></div>
		<?php if ( in_array( 'schedules', $siteskiff_data['issues'], true ) ) : ?>
			<p role="status"><?php echo esc_html( $siteskiff_tr( 'Check the schedule. Some records may be unavailable.', 'راجع الجدولة. بعض السجلات قد تكون غير متاحة.' ) ); ?></p>
		<?php endif; ?>
		<p><?php echo esc_html( $siteskiff_tr( 'Retained copies in the last 28 days', 'النسخ المحفوظة خلال آخر ٢٨ يومًا' ) ) . ' · ' . (int) array_sum( $siteskiff_data['days'] ); ?></p>
		<div class="sk-days" aria-hidden="true">
		<?php foreach ( $siteskiff_data['days'] as $siteskiff_day => $siteskiff_copies ) : ?><i title="<?php echo esc_attr( "$siteskiff_day · $siteskiff_copies" ); ?>" class="level-<?php echo (int) min( 2, $siteskiff_copies ); ?>"></i><?php endforeach; ?>
		</div>
		<?php if ( ! $siteskiff_local ) : ?>
			<p><?php echo esc_html( $siteskiff_tr( 'No scheduled copies here yet. Set a time for files or database tables.', 'لا توجد نسخ مجدولة محفوظة حتى الآن. حدّد موعدًا للملفات أو قاعدة البيانات.' ) ); ?></p>
		<?php endif; ?>
		<?php foreach ( array_slice( $siteskiff_local, 0, 3 ) as $siteskiff_event ) : ?>
			<div class="sk-line sk-record"><b><?php echo 'files' === $siteskiff_event['kind'] ? esc_html( $siteskiff_tr( 'Files', 'الملفات' ) ) : esc_html( $siteskiff_tr( 'Database', 'قاعدة البيانات' ) ); ?></b><time><?php echo esc_html( wp_date( 'd M · H:i', $siteskiff_event['time'] ) ); ?></time><bdi><?php echo esc_html( size_format( $siteskiff_event['bytes'], 1 ) ); ?></bdi></div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
</div>
<p class="sk-note"><?php echo esc_html( $siteskiff_tr( 'Test sites only. Keep an independent backup before making changes.', 'للمواقع التجريبية فقط. احتفظ بنسخة مستقلة قبل أي تغييرات.' ) ); ?></p>
