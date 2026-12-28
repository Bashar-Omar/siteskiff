<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ssi" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_import' ) ); ?>">
	<summary>Import a backup <small>Private inbox</small></summary>
	<p>Choose a trusted SiteSkiff .ssk.zip or encrypted .ssx. Uploads stay outside the web root. Inspecting a package leaves live content untouched.</p>
	<button type="button" id="ssi-local" hidden></button>
	<div id="ssi-picker">
		<label>Portable archive <input type="file" id="ssi-file" accept=".zip,.ssx"></label>
		<button type="button" id="ssi-upload" disabled>Upload</button>
	</div>
	<progress id="ssi-progress" aria-label="Upload progress" max="1" hidden></progress>
	<p id="ssi-status" role="status" aria-live="polite"></p>
	<div id="ssi-unlock" hidden>
		<p>Only unlock on a trusted HTTPS site. This sends your recovery key to this WordPress server for this request. To keep the key offline, decrypt with tools/ssx.php and upload the recovered ZIP.</p>
		<label>Recovery key file <input type="file" id="ssi-key" accept=".key"></label>
		<button type="button" id="ssi-open">Unlock and inspect</button>
	</div>
	<div id="ssi-card"  hidden>
		<div class="ss-columns" id="ssi-preview"></div>
		<p>Destination accounts, logins and administrator settings stay in place. Existing GUIDs remain unchanged. Estimates include space for staging and rollback. Confirm database storage separately.</p>
		<details><summary>Rehearse a selective restore</summary>
			<p>Use a disposable local or staging site with writers and outgoing integrations stopped. The command below prepares eight content tables without replacing live data. Only use packages you trust. Destination user IDs must already match.</p>
			<pre>wp siteskiff restore prepare --scope=content --offline --trusted --user=ADMIN</pre>
			<p>For supported image files choose images or both. Review the plan and recovery steps in docs/restore.md before switching. Production is blocked.</p>
		</details>
		<button type="button" id="ssi-report" class="ss-secondary">Save summary</button>
	</div>
	<div class="ss-actions">
		<button type="button" id="ssi-pause" hidden>Pause upload</button>
		<button type="button" id="ssi-inspect" hidden>Inspect package</button>
		<button type="button" id="ssi-refresh" class="ss-secondary">Refresh</button>
		<button type="button" id="ssi-clear" class="ss-secondary" hidden>Remove from inbox</button>
	</div>
	<p id="ssi-error" role="alert"></p>
</details>
