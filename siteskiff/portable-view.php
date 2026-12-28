<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'export' ) ) {
	return;
}
?>
<details id="ss-portable" class="ss-portable" open>
	<summary>Portable site <small>Files + InnoDB · .ssk.zip</small></summary>
	<p>Build one download from local content and all eligible database tables. Files and tables are captured at different times. Pause site changes first.</p>
	<fieldset id="ss-groups"><legend>Content to include</legend>
	<?php foreach ( \SiteSkiff\Portable\Planner::GROUPS as $group ) : ?>
		<label><input type="checkbox" value="<?php echo esc_attr( $group ); ?>" checked><?php echo esc_html( ucfirst( $group ) ); ?></label>
	<?php endforeach; ?>
	</fieldset>
	<div class="ss-actions">
		<button type="button" id="ss-plan">Review scope</button>
		<button type="button" class="ss-secondary" id="ss-save">Save recipe</button>
		<button type="button" class="ss-secondary" id="ss-load">Load recipe</button>
		<input type="file" id="ss-recipe" accept=".json" hidden>
	</div>
	<p id="ss-plan-note" role="status"></p>
	<div id="ss-preview" hidden>
		<div class="ss-columns">
			<div><b>Content roots</b><ul id="ss-included"></ul></div>
			<div><b>Database tables</b><ul id="ss-tables"></ul></div>
			<div><b>Outside this backup</b><ul id="ss-excluded"></ul></div>
		</div>
		<label><input type="checkbox" id="ss-private"> I reviewed the tables and will store this unencrypted package privately. Only selective lab restores are available.</label>
		<button type="button" id="ss-bundle" disabled>Scan files for review</button>
	</div>
</details>
