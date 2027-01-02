<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'export' ) ) {
	return;
}
?>
<details id="ss-portable" class="ss-portable" open>
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Portable site' ) ); ?> <small><?php echo esc_html( \SiteSkiff\Language::text( 'Files + InnoDB · .ssk.zip' ) ); ?></small></summary>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Build one download from local content and all eligible database tables. Files and tables are captured at different times. Pause site changes first.' ) ); ?></p>
	<fieldset id="ss-groups"><legend><?php echo esc_html( \SiteSkiff\Language::text( 'Content to include' ) ); ?></legend>
	<?php foreach ( \SiteSkiff\Portable\Planner::GROUPS as $siteskiff_group ) : ?>
		<label><input type="checkbox" value="<?php echo esc_attr( $siteskiff_group ); ?>" checked><?php echo esc_html( \SiteSkiff\Language::text( ucfirst( $siteskiff_group ) ) ); ?></label>
	<?php endforeach; ?>
	</fieldset>
	<div class="ss-actions">
		<button type="button" id="ss-plan"><?php echo esc_html( \SiteSkiff\Language::text( 'Review scope' ) ); ?></button>
		<button type="button" class="ss-secondary" id="ss-save"><?php echo esc_html( \SiteSkiff\Language::text( 'Save recipe' ) ); ?></button>
		<button type="button" class="ss-secondary" id="ss-load"><?php echo esc_html( \SiteSkiff\Language::text( 'Load recipe' ) ); ?></button>
		<input type="file" id="ss-recipe" accept=".json" hidden>
	</div>
	<p id="ss-plan-note" role="status"></p>
	<div id="ss-preview" hidden>
		<div class="ss-columns">
			<div><b><?php echo esc_html( \SiteSkiff\Language::text( 'Content roots' ) ); ?></b><ul id="ss-included"></ul></div>
			<div><b><?php echo esc_html( \SiteSkiff\Language::text( 'Database tables' ) ); ?></b><ul id="ss-tables"></ul></div>
			<div><b><?php echo esc_html( \SiteSkiff\Language::text( 'Outside this backup' ) ); ?></b><ul id="ss-excluded"></ul></div>
		</div>
		<label><input type="checkbox" id="ss-private"> <?php echo esc_html( \SiteSkiff\Language::text( 'I reviewed the tables and will store this unencrypted package privately. Only selective lab restores are available.' ) ); ?></label>
		<button type="button" id="ss-bundle" disabled><?php echo esc_html( \SiteSkiff\Language::text( 'Scan files for review' ) ); ?></button>
	</div>
</details>
