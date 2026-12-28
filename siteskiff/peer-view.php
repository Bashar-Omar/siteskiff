<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ssp" data-nonce="<?php echo esc_attr( wp_create_nonce( 'siteskiff_pair' ) ); ?>">
	<summary>Direct transfer <small>Site to site</small></summary>
	<?php if ( ! is_ssl() ) : ?>
		<p>Direct transfer requires HTTPS on both sites. Use a portable file if either host is private.</p>
	<?php else : ?>
	<p>Use the WordPress address of each installation, including its subfolder. Compare both fingerprints privately. Only pair test sites you control.</p>
	<div class="ss-columns">
		<section>
			<h3>01 &nbsp; Send a ready package</h3>
			<p id="ssp-source" role="status"></p>
			<div id="ssp-offer">
				<label>New WordPress address <input type="url" id="ssp-to" placeholder="https://new.example"></label>
				<button data-op="issue">Create 10-minute code</button>
			</div>
			<label id="ssp-share" hidden>Copy once and keep private <textarea id="ssp-output" readonly rows="3" spellcheck="false"></textarea></label>
			<button data-op="approve" hidden>Fingerprints match · approve</button>
			<button data-op="revoke" hidden>Revoke access</button>
		</section>
		<section>
			<h3>02 &nbsp; Receive in the private inbox</h3>
			<p id="ssp-target" role="status"></p>
			<div id="ssp-connect">
				<label>Old WordPress address <input type="url" id="ssp-from" placeholder="https://old.example"></label>
				<label>One-time code <input type="password" id="ssp-code" autocomplete="off"></label>
				<button data-op="claim">Pair sites</button>
			</div>
			<progress id="ssp-progress" aria-label="Received bytes" max="1" hidden></progress>
			<button data-op="pull" hidden>Confirm and pull</button>
			<button id="ssp-pause" hidden>Pause after batch</button>
			<button data-op="cancel" hidden>Disconnect</button>
		</section>
	</div>
	<div class="ss-actions"><button data-op="status">Refresh both panels</button></div>
	<p id="ssp-error" role="alert"></p>
	<p>Keep this tab open during a pull. Reopen and resume after interruptions. If blocked, disconnect, revoke at the source and upload the same .ssk.zip below. No content is applied automatically.</p>
	<?php endif; ?>
</details>
