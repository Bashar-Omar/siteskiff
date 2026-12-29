<?php
defined( 'ABSPATH' ) || exit;
$labels = $arabic ? array(
	'snapshot' => 'نسخة ملفات', 'portable' => 'حزمة شاملة', 'upload' => 'رفع أرشيف',
	'peer_pull' => 'استقبال مباشر', 'drive' => 'Google Drive', 'selective_cli' => 'استرجاع انتقائي عبر CLI',
) : array(
	'snapshot' => 'File snapshot', 'portable' => 'Portable package', 'upload' => 'Archive upload',
	'peer_pull' => 'Direct pull', 'drive' => 'Google Drive', 'selective_cli' => 'Selective CLI restore',
);
$reasons = $arabic ? array(
	'storage' => 'تأكد من التخزين الخاص وصلاحية الكتابة وعدم انشغال المهمة', 'zip' => 'فعّل ZipArchive',
	'mysqli' => 'فعّل mysqli', 'upload' => 'راجع حد رفع الملفات', 'export' => 'صلاحية التصدير مطلوبة',
	'import' => 'صلاحية الاستيراد مطلوبة', 'https' => 'استخدم HTTPS للموقع والإدارة', 'sodium' => 'فعّل Sodium',
	'drive_settings' => 'راجع إعدادات Drive على الخادم', 'outbound' => 'الاتصال الخارجي محظور',
	'peer_url' => 'عنوان الموقع غير مدعوم للنقل المباشر', 'curl_multi' => 'فعّل cURL Multi', 'dns' => 'راجع توفر استعلامات DNS',
	'isolated' => 'الاسترجاع محصور في بيئة تجريبية معزولة',
) : array(
	'storage' => 'Check private storage, write access and active jobs', 'zip' => 'Enable ZipArchive',
	'mysqli' => 'Enable mysqli', 'upload' => 'Check the upload size limit', 'export' => 'Export access required',
	'import' => 'Import access required', 'https' => 'Use HTTPS for WordPress and admin', 'sodium' => 'Enable Sodium',
	'drive_settings' => 'Check Drive configuration on the host', 'outbound' => 'Outbound access is restricted',
	'peer_url' => 'WordPress address unsupported for direct pull', 'curl_multi' => 'Enable cURL multi', 'dns' => 'Check DNS lookup support',
	'isolated' => 'Restore requires an isolated test installation',
);
?>
<details id="ss-host" class="ss-host">
	<summary><?php echo $arabic ? 'متطلبات التشغيل' : 'Host requirements'; ?></summary>
	<p><?php echo $arabic ? 'الفحص محلي. الاتصال بالخدمات الخارجية ومساحة كل نسخة بيتراجعوا بشكل منفصل.' : 'Local checks only. Verify remote connectivity and available space separately for each job.'; ?></p>
	<dl>
		<?php foreach ( $doctor['checks'] as $feature => $check ) : ?>
			<div>
				<dt><?php echo esc_html( $labels[ $feature ] ); ?></dt>
				<dd class="<?php echo $check['passed'] ? 'ss-host-ok' : 'ss-host-needed'; ?>">
					<?php if ( $check['passed'] ) : ?>
						<?php echo $arabic ? 'المتطلبات المحلية متوفرة' : 'Local checks passed'; ?>
					<?php else : ?>
						<?php echo esc_html( implode( ' · ', array_map( static fn( $key ) => $reasons[ $key ], $check['missing'] ) ) ); ?>
					<?php endif; ?>
				</dd>
			</div>
		<?php endforeach; ?>
	</dl>
</details>
