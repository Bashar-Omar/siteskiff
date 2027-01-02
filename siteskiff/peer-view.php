<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ssp" data-nonce="<?php echo esc_attr( wp_create_nonce( 'siteskiff_pair' ) ); ?>">
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Direct transfer' ) ); ?> <small><?php echo esc_html( \SiteSkiff\Language::text( 'Site to site' ) ); ?></small></summary>
	<?php if ( ! is_ssl() ) : ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Direct transfer requires HTTPS on both sites. Use a portable file if either host is private.' ) ); ?></p>
	<?php else : ?>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Use the WordPress address of each installation, including its subfolder. Compare both fingerprints privately. Only pair test sites you control.' ) ); ?></p>
	<div class="ss-columns">
		<section>
			<h3><?php echo esc_html( \SiteSkiff\Language::text( 'Send a ready package' ) ); ?></h3>
			<p id="ssp-source" tabindex="-1" role="status" aria-atomic="true"></p>
			<div id="ssp-offer">
				<label><?php echo esc_html( \SiteSkiff\Language::text( 'New WordPress address' ) ); ?> <input type="url" id="ssp-to" placeholder="https://new.example"></label>
				<button data-op="issue"><?php echo esc_html( \SiteSkiff\Language::text( 'Create 10-minute code' ) ); ?></button>
			</div>
			<div id="ssp-share" hidden>
				<button type="button" id="ssp-copy"><?php echo esc_html( \SiteSkiff\Language::text( 'Copy private code' ) ); ?></button>
				<span role="status" id="ssp-copied"></span>
				<label><?php echo esc_html( \SiteSkiff\Language::text( 'Copy once and keep private' ) ); ?> <textarea id="ssp-output" dir="ltr" autocomplete="off" readonly rows="3" spellcheck="false"></textarea></label>
			</div>
			<button data-op="approve" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Fingerprints match · approve' ) ); ?></button>
			<button data-op="revoke" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Revoke access' ) ); ?></button>
		</section>
		<section>
			<h3><?php echo esc_html( \SiteSkiff\Language::text( 'Receive in the private inbox' ) ); ?></h3>
			<p id="ssp-target" tabindex="-1"></p>
			<div id="ssp-connect">
				<label><?php echo esc_html( \SiteSkiff\Language::text( 'Old WordPress address' ) ); ?> <input type="url" id="ssp-from" placeholder="https://old.example"></label>
				<label><?php echo esc_html( \SiteSkiff\Language::text( 'One-time code' ) ); ?> <input type="password" id="ssp-code" dir="ltr" maxlength="1800" autocomplete="off"></label>
				<button data-op="claim"><?php echo esc_html( \SiteSkiff\Language::text( 'Pair sites' ) ); ?></button>
			</div>
			<span class="screen-reader-text" role="status" aria-atomic="true" id="ssp-announce"></span>
			<progress id="ssp-progress" aria-label="<?php echo esc_attr( \SiteSkiff\Language::text( 'Received bytes' ) ); ?>" max="1" hidden></progress>
			<label id="ssp-pace-label" hidden><input type="checkbox" id="ssp-pace"> <?php echo esc_html( \SiteSkiff\Language::text( 'Shared hosting · wait 3 seconds between batches' ) ); ?></label>
			<button data-op="pull" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Confirm and pull' ) ); ?></button>
			<button id="ssp-pause" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Pause after batch' ) ); ?></button>
			<button data-op="cancel" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Disconnect' ) ); ?></button>
		</section>
	</div>
	<div class="ss-actions"><button data-op="status"><?php echo esc_html( \SiteSkiff\Language::text( 'Refresh both panels' ) ); ?></button></div>
	<p id="ssp-error" tabindex="-1" role="alert"></p>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Keep this tab open during a pull. Reopen and resume after interruptions. If blocked, disconnect, revoke at the source and upload the same .ssk.zip in Import. No content is applied automatically.' ) ); ?></p>
	<?php endif; ?>
</details>
