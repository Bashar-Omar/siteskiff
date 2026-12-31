<?php
defined( 'ABSPATH' ) || exit;
$arabic = \SiteSkiff\Language::arabic();
?>
<div class="wrap ss-lab" lang="<?php echo $arabic ? 'ar' : 'en'; ?>" dir="<?php echo $arabic ? 'rtl' : 'ltr'; ?>" id="ss" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_job' ) ); ?>" data-ready="<?php echo esc_attr( $doctor['storage'] || ! empty( $doctor['busy'] ) ? '1' : '0' ); ?>">
<div class="ss-top">
	<h1><span aria-hidden="true">◩</span> SiteSkiff <small><?php echo esc_html( get_file_data( __DIR__ . '/siteskiff.php', array( 'plugin' => 'Version' ) )['plugin'] ); ?></small></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="siteskiff_language">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'siteskiff_language' ) ); ?>">
		<button name="language" value="<?php echo $arabic ? 'en' : 'ar'; ?>"><?php echo $arabic ? 'English' : 'العربية'; ?></button>
	</form>
</div>
<nav class="ss-nav" aria-label="<?php echo esc_attr( \SiteSkiff\Language::text( 'Skip to tools' ) ); ?>">
	<?php if ( \SiteSkiff\Import\Controller::allowed() ) : ?>
		<?php foreach ( array( 'ss-portable' => 'Backup', 'ssi' => 'Receive', 'ssp' => 'Transfer', 'ss-cloud' => 'Protection', 'ss-schedules' => 'Schedules' ) as $target => $label ) : ?>
			<a href="#<?php echo esc_attr( $target ); ?>"><?php echo esc_html( \SiteSkiff\Language::text( $label ) ); ?></a>
		<?php endforeach; ?>
	<?php endif; ?>
</nav>
<?php require __DIR__ . '/host-view.php'; ?>
<?php require __DIR__ . '/portable-view.php'; ?>
<?php require __DIR__ . '/import-view.php'; ?>
<?php require __DIR__ . '/peer-view.php'; ?>
<?php require __DIR__ . '/cloud-view.php'; ?>
<?php do_action( 'siteskiff_history_view' ); ?>
<?php do_action( 'siteskiff_replica_panel' ); ?>
<form id="ss-files" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="siteskiff_export">
	<?php wp_nonce_field( 'siteskiff_export' ); ?>
	<header>
		<b><?php echo esc_html( \SiteSkiff\Language::text( 'LOCAL FILES' ) ); ?></b>
		<h2><?php echo esc_html( \SiteSkiff\Language::text( 'File snapshots' ) ); ?></h2>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Save selected components and local media. Use Portable site above to include database tables. Site restore is not included. Keep exports private.' ) ); ?></p>
	</header>
	<div class="ss-rail">
		<details><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Server check' ) ); ?></summary>
		<p><?php echo esc_html( sprintf( 'PHP %s · memory %s · ZIP %s · compression %s · private storage %s · free %s', $doctor['php'], $doctor['memory'], $doctor['zip'] ? 'yes' : 'no', $doctor['zlib'] ? 'yes' : 'no', $doctor['storage'] ? 'ready' : 'unavailable or busy', null === $doctor['free'] ? 'unknown' : size_format( $doctor['free'] ) ) ); ?></p>
		<button type="button" id="ss-report"><?php echo esc_html( \SiteSkiff\Language::text( 'Download redacted report' ) ); ?></button>
		<script type="application/json" id="ss-info"><?php echo wp_json_encode( $doctor, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script></details>
		<div id="ss-job" hidden>
			<strong id="ss-phase" role="status" aria-live="polite" aria-atomic="true"></strong>
			<progress id="ss-progress" aria-label="<?php echo esc_attr( \SiteSkiff\Language::text( 'Current phase' ) ); ?>" aria-describedby="ss-count"></progress>
			<p id="ss-count"></p><p id="ss-scope" hidden></p>
			<details id="ss-skips"><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Exclusions' ) ); ?></summary><pre></pre></details>
			<div class="ss-actions">
				<button type="button" id="ss-pause"><?php echo esc_html( \SiteSkiff\Language::text( 'Pause' ) ); ?></button>
				<a id="ss-review" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Download private file list' ) ); ?></a>
				<button type="button" id="ss-resume"><?php echo esc_html( \SiteSkiff\Language::text( 'Continue' ) ); ?></button>
				<a id="ss-download" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Download .ssk' ) ); ?></a>
				<button type="button" id="ss-discard"><?php echo esc_html( \SiteSkiff\Language::text( 'Discard' ) ); ?></button>
			</div>
		</div>
		<p id="ss-alert" role="alert"></p>
		<?php if ( ! $doctor['storage'] && empty( $doctor['busy'] ) ) : ?>
			<p><?php echo esc_html( \SiteSkiff\Language::text( 'Resumable snapshots require 64-bit PHP and private storage with file locks outside the web root. Check SITESKIFF_STORAGE_DIR.' ) ); ?></p>
		<?php endif; ?>
	</div>
	<section id="ss-select">
	<?php foreach ( array( 'plugins' => \SiteSkiff\Language::text( 'Plugins' ), 'themes' => \SiteSkiff\Language::text( 'Themes' ), 'uploads' => \SiteSkiff\Language::text( 'Media by month' ) ) as $type => $title ) : ?>
		<fieldset><legend><?php echo esc_html( $title ); ?></legend>
		<?php if ( 'uploads' === $type ) : ?>
			<small><?php echo esc_html( \SiteSkiff\Language::text( 'Local YYYY/MM folders only. Offloaded, missing or ungrouped media may be absent.' ) ); ?></small>
		<?php endif; ?>
		<?php foreach ( $items as $key => $item ) : ?>
			<?php if ( $type === $item['type'] ) : ?>
			<label><input type="checkbox" data-parent="<?php echo esc_attr( $item['parent'] ?? '' ); ?>" name="components[]" value="<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $item['label'] ); ?><small><?php echo esc_html( $key ); ?></small></span></label>
			<?php endif; ?>
		<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>
	</section>
	<footer id="ss-create">
	<details id="ss-browser"><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Choose a single subfolder' ) ); ?></summary>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Check one theme, plugin folder or media month above. Open a child folder to narrow the snapshot. Folder choices expire in one hour.' ) ); ?></p>
	<div class="ss-actions"><button type="button" id="ss-browse"><?php echo esc_html( \SiteSkiff\Language::text( 'Browse selected folder' ) ); ?></button><button type="button" id="ss-reset"><?php echo esc_html( \SiteSkiff\Language::text( 'Reset' ) ); ?></button></div>
	<strong id="ss-path" role="status"></strong><div class="ss-actions" id="ss-children"></div></details>
	<details id="ss-audit"><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Check local media availability' ) ); ?></summary>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Checks originals registered in the Media Library. Remote files and thumbnails are not downloaded.' ) ); ?></p>
	<button type="button" id="ss-media"><?php echo esc_html( \SiteSkiff\Language::text( 'Check originals' ) ); ?></button><p role="status" id="ss-media-result"></p></details>
	<details id="ss-filter"><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Filter snapshot files' ) ); ?></summary>
	<div class="ss-actions">
	<label><?php echo esc_html( \SiteSkiff\Language::text( 'Extensions' ) ); ?><input id="ss-extensions" placeholder="jpg, png, webp" maxlength="256"></label>
	<label><?php echo esc_html( \SiteSkiff\Language::text( 'Modified since (UTC)' ) ); ?><input id="ss-since" type="date"></label>
	<label><?php echo esc_html( \SiteSkiff\Language::text( 'Min KiB' ) ); ?><input id="ss-minimum" type="number" min="0"></label>
	<label><?php echo esc_html( \SiteSkiff\Language::text( 'Max KiB' ) ); ?><input id="ss-maximum" type="number" min="0"></label>
	</div></details>
	<p id="ss-parent" role="status"></p><button hidden id="ss-add" type="button"><?php echo esc_html( \SiteSkiff\Language::text( 'Include parent themes' ) ); ?></button>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Use a resumable .ssk for large files. Keep this tab open to process or return within 24 hours to continue. Convert to ZIP on your computer with the repository reader. Hidden paths, links, caches and some archive or sensitive formats are excluded.' ) ); ?></p>
	<div class="ss-actions">
	<button type="button" id="ss-start" disabled><?php echo esc_html( \SiteSkiff\Language::text( 'Create snapshot' ) ); ?></button>
	<?php if ( $ready ) : ?>
	<button type="submit" id="ss-quick"><?php echo esc_html( \SiteSkiff\Language::text( 'Quick ZIP ↓' ) ); ?></button>
	<?php endif; ?>
	</div>
	<small><?php echo esc_html( \SiteSkiff\Language::text( 'Quick ZIP is for plugins and themes only. 24 MiB total, 8 MiB per file, 12,000 files.' ) ); ?></small>
	</footer>
</form>
<?php do_action( 'siteskiff_schedule_view' ); ?>
<?php require __DIR__ . '/database-view.php'; ?>
</div>
