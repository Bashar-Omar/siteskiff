<?php
use SiteSkiff\Admin;

defined( 'ABSPATH' ) || exit;
$passed = count( array_filter( array_column( $data['checks'], 'passed' ) ) );
$total = count( $data['checks'] );
$job = $data['job'];
$current = $job && 'idle' !== $job['phase'];
$done = $current && 'ready' === $job['phase'];
$tasks = array(
	'files' => array( 'media-document', $tr( 'Files', 'الملفات' ) ),
	'database' => array( 'database', $tr( 'Database', 'قاعدة البيانات' ) ),
	'inbox' => array( 'upload', $tr( 'Import', 'استيراد' ) ),
	'transfer' => array( 'randomize', $tr( 'Transfer', 'نقل الموقع' ) ),
);
$cloud = $data['cloud'];
$local = $data['events'];
$drive_status = ! empty( $cloud['error'] ) ? $tr( 'Needs attention', 'يتطلب مراجعة' ) :
	( ! empty( $cloud['connected'] ) ? $tr( 'Connected', 'متصل' ) : $tr( 'Connect', 'ربط الحساب' ) );
?>
<div class="sk-grid">
	<div class="sk-cover">
		<h2><?php echo $current ? ( $done ? esc_html( $tr( 'Backup ready', 'نسختك جاهزة' ) ) : esc_html( $tr( 'Backup in progress', 'نسخة قيد التجهيز' ) ) ) : esc_html( $tr( 'Back up your site', 'انسخ موقعك' ) ); ?></h2>
		<p><?php
		if ( $current ) {
			echo ! empty( $job['error'] ) ? esc_html( $tr( 'Review the stopped job before starting again.', 'راجع المهمة المتوقفة قبل البدء من جديد.' ) ) :
				( ! empty( $job['portable'] ) ? esc_html( $tr( 'Portable site package', 'حزمة الموقع' ) ) : esc_html( $tr( 'File snapshot', 'نسخة ملفات' ) ) );
		} else {
			echo current_user_can( 'export' ) ? esc_html( $tr( 'Keep files and database tables together in one portable package.', 'اجمع ملفات الموقع وجداول قاعدة البيانات في حزمة واحدة.' ) ) : esc_html( $tr( 'Choose local files for a snapshot.', 'اختر ملفات محلية للنسخ.' ) );
		}
		?></p>
		<a href="<?php echo esc_url( Admin::url( $current && empty( $job['portable'] ) ? 'files' : 'backup' ) ); ?>"><span class="dashicons dashicons-<?php echo $current ? 'portfolio' : 'plus-alt2'; ?>" aria-hidden="true"></span><?php echo $current ? esc_html( $tr( 'Open backup', 'فتح النسخة' ) ) : esc_html( $tr( 'New backup', 'نسخة جديدة' ) ); ?></a>
	</div>
	<a href="<?php echo esc_url( Admin::url( 'system' ) ); ?>" class="sk-panel sk-health">
		<h2><?php echo esc_html( $tr( 'Host checks', 'فحص الاستضافة' ) ); ?></h2>
		<div class="sk-meter" style="--ratio:<?php echo (int) round( 100 * $passed / $total ); ?>%"><b dir="ltr"><?php echo (int) $passed; ?><small> / <?php echo (int) $total; ?></small></b></div>
		<span><?php echo esc_html( $tr( 'Review requirements', 'مراجعة المتطلبات' ) ); ?></span>
	</a>
	<div class="sk-tools"><h2><?php echo esc_html( $tr( 'Quick actions', 'وصول سريع' ) ); ?></h2>
	<div class="sk-actions">
	<?php foreach ( $tasks as $key => list( $icon, $label ) ) : ?>
		<?php if ( Admin::screen( $key ) === $key ) : ?>
		<a class="sk-<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( Admin::url( $key ) ); ?>"><span aria-hidden="true" class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>"></span><?php echo esc_html( $label ); ?></a>
		<?php endif; ?>
	<?php endforeach; ?>
	</div></div>
	<div class="sk-panel sk-storage">
		<h2><?php echo esc_html( $tr( 'Storage & delivery', 'التخزين والإرسال' ) ); ?></h2>
		<a href="<?php echo esc_url( Admin::url( 'system' ) ); ?>"><span><?php echo esc_html( $tr( 'Free on host', 'المتاح على الخادم' ) ); ?></span><bdi><?php echo null === $doctor['free'] ? '—' : esc_html( size_format( $doctor['free'], 1 ) ); ?></bdi></a>
		<?php if ( isset( $pages['drive'] ) ) : ?>
		<a href="<?php echo esc_url( Admin::url( 'drive' ) ); ?>"><span>Google Drive</span><b><?php echo in_array( 'drive', $data['issues'], true ) ? esc_html( $tr( 'Check settings', 'راجع الإعدادات' ) ) : esc_html( $drive_status ); ?></b></a>
		<?php if ( ! empty( $cloud['pending'] ) ) : ?><p><?php echo esc_html( $tr( 'In queue', 'قيد الانتظار' ) ) . ' ' . (int) $cloud['pending']; ?></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( isset( $pages['schedules'] ) ) : ?>
		<a href="<?php echo esc_url( Admin::url( 'schedules' ) ); ?>"><span><?php echo esc_html( $tr( 'Next backup', 'النسخة القادمة' ) ); ?></span><b><?php echo in_array( 'schedules', $data['issues'], true ) ? esc_html( $tr( 'Review', 'مراجعة' ) ) : ( $data['next'] ? esc_html( wp_date( 'd M · H:i', min( $data['next'] ) ) ) : esc_html( $tr( 'Set schedule', 'ضبط الموعد' ) ) ); ?></b></a>
		<?php endif; ?>
	</div>
	<?php if ( isset( $pages['schedules'] ) ) : ?>
	<div class="sk-panel sk-activity">
		<div class="sk-line"><h2><?php echo esc_html( $tr( 'Scheduled backups', 'النسخ المجدولة' ) ); ?></h2><a href="<?php echo esc_url( Admin::url( 'schedules' ) ); ?>"><?php echo esc_html( $tr( 'Manage', 'إدارة' ) ); ?></a></div>
		<?php if ( in_array( 'schedules', $data['issues'], true ) ) : ?>
			<p role="status"><?php echo esc_html( $tr( 'Check the schedule. Some records may be unavailable.', 'راجع الجدولة. بعض السجلات قد تكون غير متاحة.' ) ); ?></p>
		<?php endif; ?>
		<p><?php echo esc_html( $tr( 'Retained copies in the last 28 days', 'النسخ المحفوظة خلال آخر ٢٨ يومًا' ) ) . ' · ' . (int) array_sum( $data['days'] ); ?></p>
		<div class="sk-days" aria-hidden="true">
		<?php foreach ( $data['days'] as $day => $copies ) : ?><i title="<?php echo esc_attr( "$day · $copies" ); ?>" class="level-<?php echo (int) min( 2, $copies ); ?>"></i><?php endforeach; ?>
		</div>
		<?php if ( ! $local ) : ?>
			<p><?php echo esc_html( $tr( 'No scheduled copies here yet. Set a time for files or database tables.', 'لا توجد نسخ مجدولة محفوظة حتى الآن. حدّد موعدًا للملفات أو قاعدة البيانات.' ) ); ?></p>
		<?php endif; ?>
		<?php foreach ( array_slice( $local, 0, 3 ) as $event ) : ?>
			<div class="sk-line sk-record"><b><?php echo 'files' === $event['kind'] ? esc_html( $tr( 'Files', 'الملفات' ) ) : esc_html( $tr( 'Database', 'قاعدة البيانات' ) ); ?></b><time><?php echo esc_html( wp_date( 'd M · H:i', $event['time'] ) ); ?></time><bdi><?php echo esc_html( size_format( $event['bytes'], 1 ) ); ?></bdi></div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
</div>
<p class="sk-note"><?php echo esc_html( $tr( 'Test sites only. Keep an independent backup before making changes.', 'للمواقع التجريبية فقط. احتفظ بنسخة مستقلة قبل أي تغييرات.' ) ); ?></p>
