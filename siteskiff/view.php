<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap ss-lab">
<h1><span>◩</span> SiteSkiff <small>ALPHA 01</small></h1>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="siteskiff_export">
	<?php wp_nonce_field( 'siteskiff_export' ); ?>
	<header>
		<b><?php esc_html_e( 'LOCAL EXPORT', 'siteskiff' ); ?></b>
		<h2><?php esc_html_e( 'Take the files you need.', 'siteskiff' ); ?></h2>
		<p><?php esc_html_e( 'Download selected folders in one ZIP with a SHA-256 inventory. No database, media library or restore.', 'siteskiff' ); ?></p>
	</header>
	<section>
	<?php foreach ( array( 'plugins' => __( 'Plugins', 'siteskiff' ), 'themes' => __( 'Themes', 'siteskiff' ) ) as $type => $title ) : ?>
		<fieldset><legend><?php echo esc_html( $title ); ?></legend>
		<?php foreach ( $items as $key => $item ) : ?>
			<?php if ( $type === $item['type'] ) : ?>
			<label><input type="checkbox" name="components[]" value="<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $item['label'] ); ?><small><?php echo esc_html( $key ); ?></small></span></label>
			<?php endif; ?>
		<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>
	</section>
	<footer>
	<p><?php esc_html_e( 'Lab limits • 24 MiB total, 8 MiB per file, 12,000 files. Hidden files, links and certain sensitive formats are skipped. Source code may contain secrets. Keep the ZIP private.', 'siteskiff' ); ?></p>
	<?php if ( ! $ready ) : ?>
		<strong><?php esc_html_e( 'Requires ZipArchive and a writable PHP temporary directory outside the web root.', 'siteskiff' ); ?></strong>
	<?php else : ?>
		<button type="submit"><?php esc_html_e( 'Download ZIP', 'siteskiff' ); ?> ↓</button>
	<?php endif; ?>
	</footer>
</form>
</div>
