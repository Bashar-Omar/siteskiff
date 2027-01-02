<?php
defined( 'ABSPATH' ) || exit;
?>
<details class="ss-routes" id="ss-routes" lang="<?php echo $arabic ? 'ar' : 'en'; ?>" dir="<?php echo $arabic ? 'rtl' : 'ltr'; ?>" <?php echo is_multisite() ? 'open' : ''; ?>>
	<summary>
		<span><?php echo $arabic ? 'خريطة النسخة التجريبية' : 'Private replica map'; ?></span>
		<small><?php echo $arabic ? 'تجهيز محلي' : 'Local setup'; ?></small>
	</summary>
	<div class="ss-routes-body">
		<p><?php echo $arabic ? 'جهّز عناوين النسخة داخل المتصفح. الملف لا يحتوي على كلمات مرور. تنزيله لا يشغّل النسخ.' : 'Plan local addresses in your browser. Downloading this password-free map does not start a copy.'; ?></p>
		<?php if ( ! $eligible ) : ?>
			<p role="status"><?php echo $arabic ? 'يتطلب المختبر قاعدة بيانات على 127.0.0.1 وموقعًا منفردًا أو شبكة واحدة تضم حتى 100 موقع.' : 'Use a database on 127.0.0.1 and a single site or one network with up to 100 sites.'; ?></p>
		<?php else : ?>
			<div class="ss-routes-grid">
				<label><?php echo $arabic ? 'اسم مجلد جديد' : 'Fresh folder name'; ?>
					<input dir="ltr" data-folder value="mirror" maxlength="49" autocomplete="off" required>
				</label>
				<label><?php echo $arabic ? 'اسم قاعدة فارغة' : 'Empty database name'; ?>
					<input dir="ltr" data-database value="ssk_clone_mirror" maxlength="58" autocomplete="off" required>
				</label>
			</div>
			<p><?php echo $arabic ? 'اختار لكل موقع عنوان مختلف ينتهي بـ .test، وممكن تضيف مسار بعده.' : 'Give each site a unique .test address with an optional path.'; ?></p>
			<div class="ss-routes-list">
				<?php foreach ( $origins as $siteskiff_id => $siteskiff_origin ) : ?>
					<label>
						<bdi dir="ltr"><?php echo esc_html( '#' . $siteskiff_id . ' · ' . $siteskiff_origin ); ?></bdi>
						<input dir="ltr" type="url" data-site="<?php echo (int) $siteskiff_id; ?>" data-main="<?php echo $siteskiff_id === $main ? '1' : '0'; ?>" required autocomplete="off" value="<?php echo esc_attr( $siteskiff_id === $main ? 'https://mirror.test' : 'https://site-' . $siteskiff_id . '.mirror.test' ); ?>">
					</label>
				<?php endforeach; ?>
			</div>
			<p data-status role="status" aria-live="polite"></p>
			<button type="button" data-download disabled><?php echo $arabic ? 'تنزيل خريطة JSON' : 'Download JSON map'; ?></button>
			<p><?php echo $arabic ? 'احفظ الملف خارج الويب بمجلد خاص. شغّل التخطيط من WP-CLI على المصدر وراجع النطاق قبل الموافقة.' : 'Move the map outside the web root to a private directory. Run planning on the source with WP-CLI and review the scope before approval.'; ?></p>
			<code dir="ltr">wp siteskiff replica plan --map=/private/skiff/map.json --user=ADMIN</code>
		<?php endif; ?>
	</div>
</details>
