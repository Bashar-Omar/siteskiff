<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ssi" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_import' ) ); ?>">
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Import a backup' ) ); ?> <small><?php echo esc_html( \SiteSkiff\Language::text( 'Private inbox' ) ); ?></small></summary>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Choose a trusted SiteSkiff .ssk.zip or encrypted .ssx. Uploads stay outside the web root. Inspecting a package leaves live content untouched.' ) ); ?></p>
	<button type="button" id="ssi-local" hidden></button>
	<div id="ssi-picker">
		<label><?php echo esc_html( \SiteSkiff\Language::text( 'Portable archive' ) ); ?> <input type="file" id="ssi-file" accept=".zip,.ssx"></label>
		<button type="button" id="ssi-upload" disabled><?php echo esc_html( \SiteSkiff\Language::text( 'Upload' ) ); ?></button>
	</div>
	<progress id="ssi-progress" aria-describedby="ssi-status" aria-label="<?php echo esc_attr( \SiteSkiff\Language::text( 'Upload progress' ) ); ?>" max="1" hidden></progress>
	<p id="ssi-status" tabindex="-1" aria-atomic="true" role="status" aria-live="polite"></p>
	<div id="ssi-unlock" hidden>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Only unlock on a trusted HTTPS site. This sends your recovery key to this WordPress server for this request. To keep the key offline, decrypt with tools/ssx.php and upload the recovered ZIP.' ) ); ?></p>
		<label><?php echo esc_html( \SiteSkiff\Language::text( 'Recovery key file' ) ); ?> <input type="file" id="ssi-key" accept=".key"></label>
		<button type="button" id="ssi-open"><?php echo esc_html( \SiteSkiff\Language::text( 'Unlock and inspect' ) ); ?></button>
	</div>
	<div id="ssi-card"  hidden>
		<div class="ss-columns" id="ssi-preview"></div>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Destination accounts, logins and administrator settings stay in place. Existing GUIDs remain unchanged. Estimates include space for staging and rollback. Confirm database storage separately.' ) ); ?></p>
		<details><summary><?php echo esc_html( \SiteSkiff\Language::text( 'Rehearse a selective restore' ) ); ?></summary>
			<p><?php echo esc_html( \SiteSkiff\Language::text( 'Use a disposable local or staging site with writers and outgoing integrations stopped. The command below prepares eight content tables without replacing live data. Only use packages you trust. Destination user IDs must already match.' ) ); ?></p>
			<pre>wp siteskiff restore prepare --scope=content --offline --trusted --user=ADMIN</pre>
			<p><?php echo esc_html( \SiteSkiff\Language::text( 'For supported image files choose images or both. Review the plan and recovery steps in docs/restore.md before switching. Production is blocked.' ) ); ?></p>
		</details>
		<button type="button" id="ssi-report" class="ss-secondary"><?php echo esc_html( \SiteSkiff\Language::text( 'Save summary' ) ); ?></button>
	</div>
	<div class="ss-actions">
		<button type="button" id="ssi-pause" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Pause upload' ) ); ?></button>
		<button type="button" id="ssi-inspect" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Inspect package' ) ); ?></button>
		<button type="button" id="ssi-refresh" class="ss-secondary"><?php echo esc_html( \SiteSkiff\Language::text( 'Refresh' ) ); ?></button>
		<button type="button" id="ssi-clear" class="ss-secondary" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Remove from inbox' ) ); ?></button>
	</div>
	<p id="ssi-error" tabindex="-1" role="alert"></p>
</details>
