<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ssi" data-token="<?php echo esc_attr( wp_create_nonce( 'siteskiff_import' ) ); ?>">
	<summary>Import a backup <small>Private inbox</small></summary>
	<p>Choose a trusted SiteSkiff .ssk.zip. Uploads stay outside the web root. Inspecting a package leaves live content untouched.</p>
	<button type="button" id="ssi-local" hidden></button>
	<div id="ssi-picker">
		<label>Portable archive <input type="file" id="ssi-file" accept=".zip"></label>
		<button type="button" id="ssi-upload" disabled>Upload</button>
	</div>
	<progress id="ssi-progress" aria-label="Upload progress" max="1" hidden></progress>
	<p id="ssi-status" role="status" aria-live="polite"></p>
	<div id="ssi-card" hidden>
		<div class="ss-columns" id="ssi-preview"></div>
		<p>Destination accounts, logins and administrator settings stay in place. Existing GUIDs remain unchanged. Estimates include space for staging and rollback. Confirm database storage separately.</p>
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
