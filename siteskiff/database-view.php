<?php
defined( 'ABSPATH' ) || exit;
?>
<details class="ss-database">
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Database export' ) ); ?> <small>InnoDB · SSDB1</small></summary>
	<?php if ( empty( $tables ) ) : ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Requires a standard single-site MySQL or MariaDB connection, mysqli, export permission and eligible tables. SQLite and custom database drop-ins are not supported.' ) ); ?></p>
	<?php else : ?>
	<form id="ss-db" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="siteskiff_database">
		<input type="hidden" name="selected_tables" value="[]">
		<?php wp_nonce_field( 'siteskiff_database' ); ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Database only. Choose all related tables. Accounts, settings and orders may contain secrets or personal data. Each table group is a guide, not an automatic dependency check. Only standard prefixed tables are listed.' ) ); ?></p>
		<div class="ss-actions"><button type="button" id="ss-all"><?php echo esc_html( \SiteSkiff\Language::text( 'Select eligible tables' ) ); ?></button><button type="button" id="ss-none"><?php echo esc_html( \SiteSkiff\Language::text( 'Clear selection' ) ); ?></button></div>
		<div class="ss-tables">
		<?php foreach ( $tables as $siteskiff_table ) : ?>
			<label><input type="checkbox" data-table value="<?php echo esc_attr( $siteskiff_table['name'] ); ?>" <?php disabled( ! $siteskiff_table['enabled'] ); ?>>
			<span><?php echo esc_html( $siteskiff_table['name'] ); ?><small><?php echo esc_html( $siteskiff_table['group'] . ' · ' . $siteskiff_table['engine'] . ' · ' . ( null === $siteskiff_table['bytes'] ? 'Size unknown' : '~' . size_format( $siteskiff_table['bytes'] ) ) . ( $siteskiff_table['enabled'] ? '' : ' · Unsupported' ) ); ?></small></span></label>
		<?php endforeach; ?>
		</div>
		<p id="ss-related" role="status"></p>
		<label><input type="checkbox" name="private_backup" value="1" required> <?php echo esc_html( \SiteSkiff\Language::text( 'I will store this unencrypted backup privately. I understand standalone database imports are unavailable.' ) ); ?></label>
		<button type="submit" disabled><?php echo esc_html( \SiteSkiff\Language::text( 'Download database' ) ); ?></button>
		<small><?php echo esc_html( \SiteSkiff\Language::text( 'Single request, no resume. For longer exports use WP-CLI. Verify the file with tools/database.py.' ) ); ?></small>
	</form>
	<?php endif; ?>
</details>
