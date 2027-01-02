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
			if ( defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST && 'plugin-install.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
				wp_enqueue_style( 'siteskiff-details', plugins_url( 'details.css', $entry ), array(), $data['Version'] );
			}
			$home = esc_url( $data['PluginURI'] );
			return (object) array(
				'name' => 'SiteSkiff', 'slug' => self::SLUG, 'version' => $data['Version'],
				'author' => '<a href="' . esc_url( $data['AuthorURI'] ) . '">' . esc_html( $data['Author'] ) . '</a>',
				'homepage' => $home, 'external' => true,
				'requires' => $data['RequiresWP'], 'requires_php' => $data['RequiresPHP'],
				'tested' => '7.2',
				'banners' => array( 'low' => plugins_url( 'assets/sea-small.webp', $entry ) ),
				'sections' => self::sections( $ar, $home, $entry, $data['Version'] ),
			);
		}, 10, 3 );
	}

	private static function sections( bool $ar, string $home, string $entry, string $version ): array {
		$language = $ar ? 'ar' : 'en';
		$wrap = static fn( $html ) => '<div class="sk-info sk-info-' . $language . '">' . $html . '</div>';
		$guide = '<a href="' . esc_url( $home . '/blob/main/docs/' . ( $ar ? 'arabic' : 'usage' ) . '.md' ) . '">' .
			( $ar ? 'دليل الاستخدام' : 'User guide' ) . '</a>';
		$description = $ar ?
			'<h3>ما الذي تريد الاحتفاظ به؟</h3><p>انسخ قالبًا واحدًا قبل تعديله، أو اجمع ملفات الموقع وجداول InnoDB المؤهلة في حزمة واحدة.</p>
			<ul><li><strong>نسخة محلية</strong> — اختر الإضافات والقوالب والوسائط حسب الشهر. أوقف العمل مؤقتًا وأكمله بنفس الحساب.</li>
			<li><strong>نقل مباشر</strong> — اربط موقعي اختبار عبر HTTPS وراجع البصمة قبل السماح بالنقل.</li>
			<li><strong>نسخ مجدولة</strong> — احتفظ بنسخ على الخادم أو اربط Google Drive لإرسال نسخ مشفّرة.</li></ul>
			<p><strong>إصدار تجريبي.</strong> استخدم بيانات وهمية وموقعًا معزولًا. احتفظ بنسخة مستقلة. تطبيق الاسترجاع يتطلب WP-CLI.</p>' :
			'<h3>What would you like to keep?</h3><p>Save a single theme before editing it, or bundle local files and eligible InnoDB tables in one portable archive.</p>
			<ul><li><strong>Local snapshots</strong> — Choose plugins, themes and media by month. Pause and resume from the same account.</li>
			<li><strong>Direct transfer</strong> — Pair two test sites over HTTPS. Check the fingerprint before approving the move.</li>
			<li><strong>Schedules</strong> — Keep copies on the host or connect Google Drive for encrypted delivery.</li></ul>
			<p><strong>Test sites only.</strong> Use synthetic data and keep an independent backup. Applying a restore requires WP-CLI.</p>';
		$install = $ar ?
			'<h3>ابدأ بنسخة صغيرة</h3><ol><li>ارفع ملف الإضافة بصيغة ZIP من صفحة الإضافات وفعّله على موقع ووردبريس منفرد.</li><li>افتح SiteSkiff ثم التشخيص. تأكد من وجود تخزين خاص خارج جذر الويب ومساحة كافية.</li><li>اختر الملفات من نظرة عامة، وحدّد قالبًا واحدًا. أنشئ النسخة ونزّلها وتحقّق منها قبل حذف النسخة المؤقتة.</li></ol>' :
			'<h3>Start with one theme</h3><ol><li>On a disposable single site, use Plugins → Add Plugin → Upload Plugin. Install the ZIP and activate it.</li><li>Open SiteSkiff → System. Check private storage outside the web root and available disk space.</li><li>In Overview → Files, select one theme. Create a snapshot, download it and verify it before discarding the local copy.</li></ol>';
		$faq = $ar ?
			'<h3>هل أحتاج إلى Google؟</h3><p>لا. النسخ المحلي مستقل. عند ربط Drive احتفظ بمفتاح الاسترجاع في مكان آمن خارج الخادم.</p><h3>هل الاستيراد يستبدل الموقع؟</h3><p>الرفع والفحص لا يغيّران المحتوى. الاسترجاع الانتقائي عبر سطر الأوامر مخصّص لبيئة اختبار معزولة بعد مراجعة الخطة.</p><h3>هل كل النسخ مشفّرة؟</h3><p>لا. احمِ الحزم العادية كبيانات خاصة. استخدم صيغة SSX للتشفير.</p>' :
			'<h3>Do I need a Google account?</h3><p>Local snapshots work offline from Google. If you connect Drive, keep the recovery key separately, off the server.</p><h3>Does importing overwrite my site?</h3><p>Uploading and inspecting leave content in place. Selective restore runs from the command line on isolated test sites after plan review.</p><h3>Is every copy encrypted?</h3><p>No. Treat ordinary archives as sensitive. Choose SSX for encryption.</p>';
		$shots = '';
		foreach ( array(
			'workspace' => $ar ? 'نظرة عامة على التخزين ومواعيد النسخ وفحوص الخادم' : 'Overview with host checks, storage and scheduled backups',
			'scope' => $ar ? 'اختيار مكونات حزمة الموقع قبل فحصها' : 'Selecting content for a portable site backup',
		) as $file => $label ) {
			$url = esc_url( plugins_url( 'assets/' . $file . '.jpg', $entry ) );
			$shots .= '<h3>' . esc_html( $label ) . '</h3><a href="' . $url . '"><img src="' . $url . '" alt="' . esc_attr( $label ) . '"></a>';
		}
		$changes = '<h3>' . esc_html( $version ) . '</h3><p>' .
			( $ar ? 'إعلانات تقدّم النسخ وتحسين التنقل بلوحة المفاتيح وحماية استجابات الإدارة.' : 'Snapshot announcements, keyboard focus improvements and stricter admin request handling.' ) .
			'</p><p><a href="' . esc_url( $home . '/blob/main/CHANGELOG.md' ) . '">' . ( $ar ? 'كل الإصدارات' : 'All releases on GitHub' ) . '</a></p>';
		return array(
			'description'  => $wrap( $description . '<p>' . $guide . '</p>' ),
			'installation' => $wrap( $install . '<p>' . $guide . '</p>' ),
			'faq'          => $wrap( $faq ),
			'screenshots'  => $wrap( $shots ),
			'changelog'    => $wrap( $changes ),
		);
	}
}
