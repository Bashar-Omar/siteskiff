<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap ss-lab" id="ss" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_job' ) ); ?>" data-ready="<?php echo esc_attr( $doctor['storage'] || ! empty( $doctor['busy'] ) ? '1' : '0' ); ?>">
<h1><span>◩</span> SiteSkiff <small>ALPHA 09</small></h1>
<?php require __DIR__ . '/cloud-view.php'; ?>
<?php require __DIR__ . '/peer-view.php'; ?>
<?php require __DIR__ . '/import-view.php'; ?>
<?php require __DIR__ . '/portable-view.php'; ?>
<?php do_action( 'siteskiff_history_view' ); ?>
<form id="ss-files" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="siteskiff_export">
	<?php wp_nonce_field( 'siteskiff_export' ); ?>
	<header>
		<b>LOCAL FILES</b>
		<h2><?php esc_html_e( 'File snapshots', 'siteskiff' ); ?></h2>
		<p><?php esc_html_e( 'Save selected components and local media. Use Portable site above to include database tables. Site restore is not included. Keep exports private.', 'siteskiff' ); ?></p>
	</header>
	<div class="ss-rail">
		<details><summary><?php esc_html_e( 'Server check', 'siteskiff' ); ?></summary>
		<p><?php echo esc_html( sprintf( 'PHP %s · memory %s · ZIP %s · compression %s · private storage %s · free %s', $doctor['php'], $doctor['memory'], $doctor['zip'] ? 'yes' : 'no', $doctor['zlib'] ? 'yes' : 'no', $doctor['storage'] ? 'ready' : 'unavailable or busy', null === $doctor['free'] ? 'unknown' : size_format( $doctor['free'] ) ) ); ?></p>
		<button type="button" id="ss-report">Download redacted report</button>
		<script type="application/json" id="ss-info"><?php echo wp_json_encode( $doctor, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script></details>
		<div id="ss-job" hidden>
			<strong id="ss-phase" role="status" aria-live="polite" aria-atomic="true"></strong>
			<progress id="ss-progress" aria-label="Current phase" aria-describedby="ss-count"></progress>
			<p id="ss-count"></p><p id="ss-scope" hidden></p>
			<details id="ss-skips"><summary>Exclusions</summary><pre></pre></details>
			<div class="ss-actions">
				<button type="button" id="ss-pause">Pause</button>
				<a id="ss-review" hidden>Download private file list</a>
				<button type="button" id="ss-resume">Continue</button>
				<a id="ss-download" hidden>Download .ssk</a>
				<button type="button" id="ss-discard">Discard</button>
			</div>
		</div>
		<p id="ss-alert" role="alert"></p>
		<?php if ( ! $doctor['storage'] && empty( $doctor['busy'] ) ) : ?>
			<p>Resumable snapshots require 64-bit PHP and private storage with file locks outside the web root. Check SITESKIFF_STORAGE_DIR.</p>
		<?php endif; ?>
	</div>
	<section id="ss-select">
	<?php foreach ( array( 'plugins' => __( 'Plugins', 'siteskiff' ), 'themes' => __( 'Themes', 'siteskiff' ), 'uploads' => __( 'Media by month', 'siteskiff' ) ) as $type => $title ) : ?>
		<fieldset><legend><?php echo esc_html( $title ); ?></legend>
		<?php if ( 'uploads' === $type ) : ?>
			<small>Local YYYY/MM folders only. Offloaded, missing or ungrouped media may be absent.</small>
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
	<details id="ss-browser"><summary>Choose a single subfolder</summary>
	<p>Check one theme, plugin folder or media month above. Open a child folder to narrow the snapshot. Folder choices expire in one hour.</p>
	<div class="ss-actions"><button type="button" id="ss-browse">Browse selected folder</button><button type="button" id="ss-reset">Reset</button></div>
	<strong id="ss-path" role="status"></strong><div class="ss-actions" id="ss-children"></div></details>
	<details id="ss-audit"><summary>Check local media availability</summary>
	<p>Checks originals registered in the Media Library. Remote files and thumbnails are not downloaded.</p>
	<button type="button" id="ss-media">Check originals</button><p role="status" id="ss-media-result"></p></details>
	<details id="ss-filter"><summary>Filter snapshot files</summary>
	<div class="ss-actions">
	<label>Extensions<input id="ss-extensions" placeholder="jpg, png, webp" maxlength="256"></label>
	<label>Modified since (UTC)<input id="ss-since" type="date"></label>
	<label>Min KiB<input id="ss-minimum" type="number" min="0"></label>
	<label>Max KiB<input id="ss-maximum" type="number" min="0"></label>
	</div></details>
	<p id="ss-parent" role="status"></p><button hidden id="ss-add" type="button">Include parent themes</button>
	<p>Use a resumable .ssk for large files. Keep this tab open to process or return within 24 hours to continue. Convert to ZIP on your computer with the repository reader. Hidden paths, links, caches and some archive or sensitive formats are excluded.</p>
	<div class="ss-actions">
	<button type="button" id="ss-start" disabled>Create snapshot</button>
	<?php if ( $ready ) : ?>
	<button type="submit" id="ss-quick">Quick ZIP ↓</button>
	<?php endif; ?>
	</div>
	<small>Quick ZIP is for plugins and themes only. 24 MiB total, 8 MiB per file, 12,000 files.</small>
	</footer>
</form>
<?php do_action( 'siteskiff_schedule_view' ); ?>
<?php require __DIR__ . '/database-view.php'; ?>
</div>
