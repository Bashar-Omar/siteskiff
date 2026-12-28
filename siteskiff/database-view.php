<?php
defined( 'ABSPATH' ) || exit;
?>
<details class="ss-database">
	<summary>Database export <small>InnoDB · SSDB1</small></summary>
	<?php if ( empty( $tables ) ) : ?>
		<p>Requires a standard single-site MySQL or MariaDB connection, mysqli, export permission and eligible tables. SQLite and custom database drop-ins are not supported.</p>
	<?php else : ?>
	<form id="ss-db" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="siteskiff_database">
		<input type="hidden" name="selected_tables" value="[]">
		<?php wp_nonce_field( 'siteskiff_database' ); ?>
		<p>Database only. Choose all related tables. Accounts, settings and orders may contain secrets or personal data. Each table group is a guide, not an automatic dependency check. Only standard prefixed tables are listed.</p>
		<div class="ss-actions"><button type="button" id="ss-all">Select eligible tables</button><button type="button" id="ss-none">Clear selection</button></div>
		<div class="ss-tables">
		<?php foreach ( $tables as $table ) : ?>
			<label><input type="checkbox" data-table value="<?php echo esc_attr( $table['name'] ); ?>" <?php disabled( ! $table['enabled'] ); ?>>
			<span><?php echo esc_html( $table['name'] ); ?><small><?php echo esc_html( $table['group'] . ' · ' . $table['engine'] . ' · ' . ( null === $table['bytes'] ? 'Size unknown' : '~' . size_format( $table['bytes'] ) ) . ( $table['enabled'] ? '' : ' · Unsupported' ) ); ?></small></span></label>
		<?php endforeach; ?>
		</div>
		<p id="ss-related" role="status"></p>
		<label><input type="checkbox" name="private_backup" value="1" required> I will store this unencrypted backup privately. I understand standalone database imports are unavailable.</label>
		<button type="submit" disabled>Download database</button>
		<small>Single request, no resume. For longer exports use WP-CLI. Verify the file with tools/database.py.</small>
	</form>
	<?php endif; ?>
</details>
