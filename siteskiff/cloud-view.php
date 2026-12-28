<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ss-cloud" data-nonce="<?php echo esc_attr( wp_create_nonce( 'siteskiff_drive' ) ); ?>">
	<summary>Encrypted backups <small>Local &amp; Google Drive</small></summary>
	<?php if ( ! is_ssl() || ! extension_loaded( 'sodium' ) ) : ?>
		<p>HTTPS and PHP sodium are required. Use tools/ssx.php offline to encrypt a portable export.</p>
	<?php else : ?>
	<p>Save the private recovery key somewhere separate first. Only the public line is needed to encrypt. Losing the private key makes a sealed copy unrecoverable. Keep your original backup.</p>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" id="ssc-form">
		<input type="hidden" name="action" value="siteskiff_seal">
		<?php wp_nonce_field( 'siteskiff_seal' ); ?>
		<button name="mode" value="key" formnovalidate>Download a new recovery key</button>
		<p><label>Public key · second line of the downloaded key file
			<input name="recipient" id="ssc-recipient" type="text" required autocomplete="off" spellcheck="false" pattern="SSK-PUBLIC-1\.[A-Za-z0-9+/]{43}=" placeholder="SSK-PUBLIC-1.…">
		</label></p>
		<input type="hidden" name="package" id="ssc-package">
		<button id="ssc-download" name="mode" value="seal" disabled>Download encrypted .ssx</button>
	</form>
	<p id="ssc-ready" role="status"></p>
	<h3>Google Drive</h3>
	<?php if ( ! \SiteSkiff\Drive\Controller::configured() ) : ?>
		<p>Optional. Configure your own OAuth web client, Drive API and private configuration constants using docs/drive.md. Register this exact callback.</p>
		<code><?php echo esc_html( \SiteSkiff\Drive\Controller::redirect() ); ?></code>
	<?php else : ?>
		<p>Only encrypted files are sent to your own Drive. Check available storage and keep local copies. Enable scheduled delivery separately after configuring Local schedules. Scheduled file and database exports open with the offline tool.</p>
		<button data-cloud="connect">Connect Google Drive</button>
		<div id="ssc-connected" hidden>
			<button data-cloud="upload">Queue ready package</button>
			<button data-cloud="schedule">Enable scheduled delivery</button>
			<button data-cloud="disconnect">Revoke Google access</button>
			<button data-cloud="forget">Disconnect locally</button>
		</div>
		<p id="ssc-state" role="status"></p>
		<progress id="ssc-progress" max="1" hidden aria-label="Drive progress"></progress>
		<button data-cloud="tick" hidden>Continue queue</button>
		<button data-cloud="drop" hidden>Remove first queued copy</button>
		<button id="ssc-stop" hidden>Stop foreground work</button>
		<div id="ssc-history"></div>
	<?php endif; ?>
	<button data-cloud="status">Refresh</button>
	<p id="ssc-error" role="alert"></p>
	<?php endif; ?>
</details>
