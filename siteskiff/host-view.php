<?php
defined( 'ABSPATH' ) || exit;
$siteskiff_labels = $siteskiff_arabic ? array(
	'snapshot' => 'نسخة ملفات', 'portable' => 'حزمة شاملة', 'upload' => 'رفع أرشيف',
	'peer_pull' => 'استقبال مباشر', 'encrypted_export' => 'تنزيل حزمة مشفّرة', 'drive' => 'Google Drive', 'selective_cli' => 'استرجاع انتقائي عبر CLI',
) : array(
	'snapshot' => 'File snapshot', 'portable' => 'Portable package', 'upload' => 'Archive upload',
	'peer_pull' => 'Direct pull', 'encrypted_export' => 'Encrypted package download', 'drive' => 'Google Drive', 'selective_cli' => 'Selective CLI restore',
);
$siteskiff_reasons = $siteskiff_arabic ? array(
	'storage' => 'تأكد من التخزين الخاص وصلاحية الكتابة وعدم انشغال المهمة', 'zip' => 'فعّل ZipArchive',
	'mysqli' => 'فعّل mysqli', 'upload' => 'ارفع الحد الأدنى المسموح به للرفع إلى ٢٤ كيلوبايت', 'export' => 'صلاحية التصدير مطلوبة',
	'import' => 'صلاحية الاستيراد مطلوبة', 'https' => 'استخدم HTTPS للموقع والإدارة', 'sodium' => 'فعّل امتداد Sodium الأصلي في PHP',
	'drive_settings' => 'راجع إعدادات Drive على الخادم', 'outbound' => 'الاتصال الخارجي محظور',
	'peer_url' => 'عنوان الموقع غير مدعوم للنقل المباشر', 'curl_multi' => 'فعّل cURL Multi', 'dns' => 'راجع توفر استعلامات DNS',
	'isolated' => 'الاسترجاع محصور في بيئة تجريبية معزولة',
) : array(
	'storage' => 'Check private storage, write access and active jobs', 'zip' => 'Enable ZipArchive',
	'mysqli' => 'Enable mysqli', 'upload' => 'Allow at least 24 KiB per upload', 'export' => 'Export access required',
	'import' => 'Import access required', 'https' => 'Use HTTPS for WordPress and admin', 'sodium' => 'Enable the native PHP Sodium extension',
	'drive_settings' => 'Check Drive configuration on the host', 'outbound' => 'Outbound access is restricted',
	'peer_url' => 'WordPress address unsupported for direct pull', 'curl_multi' => 'Enable cURL multi', 'dns' => 'Check DNS lookup support',
	'isolated' => 'Restore requires an isolated test installation',
);
?>
<details id="ss-host" class="ss-host">
	<summary><?php echo $siteskiff_arabic ? 'متطلبات التشغيل' : 'Host requirements'; ?></summary>
	<p><?php echo $siteskiff_arabic ? 'الفحص محلي. الاتصال بالخدمات الخارجية ومساحة كل نسخة بيتراجعوا بشكل منفصل.' : 'Local checks only. Verify remote connectivity and available space separately for each job.'; ?></p>
	<dl>
		<?php foreach ( $doctor['checks'] as $siteskiff_feature => $siteskiff_check ) : ?>
			<div>
				<dt><?php echo esc_html( $siteskiff_labels[ $siteskiff_feature ] ); ?></dt>
				<dd class="<?php echo $siteskiff_check['passed'] ? 'ss-host-ok' : 'ss-host-needed'; ?>">
					<?php if ( $siteskiff_check['passed'] ) : ?>
						<?php echo $siteskiff_arabic ? 'المتطلبات المحلية متوفرة' : 'Local checks passed'; ?>
					<?php else : ?>
						<?php echo esc_html( implode( ' · ', array_map( static fn( $siteskiff_key ) => $siteskiff_reasons[ $siteskiff_key ], $siteskiff_check['missing'] ) ) ); ?>
					<?php endif; ?>
				</dd>
			</div>
		<?php endforeach; ?>
	</dl>
</details>
