<?php
defined( 'ABSPATH' ) || exit;
if ( ! \SiteSkiff\Import\Controller::allowed() ) {
	return;
}
?>
<details class="ss-portable ss-inbox" id="ss-cloud" data-inbox="<?php echo esc_url( \SiteSkiff\Admin::url( 'inbox' ) ); ?>" data-client="<?php echo \SiteSkiff\Drive\WebClient::enabled() ? '1' : '0'; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'siteskiff_drive' ) ); ?>">
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Encrypted backups' ) ); ?> <small><?php echo esc_html( \SiteSkiff\Language::text( 'Local & Google Drive' ) ); ?></small></summary>
	<?php if ( ! is_ssl() || ! extension_loaded( 'sodium' ) ) : ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'HTTPS and PHP sodium are required. Use tools/ssx.php offline to encrypt a portable export.' ) ); ?></p>
	<?php else : ?>
	<div class="sk-drive">
	<section><h3>Google Drive</h3>
	<?php
	if ( \SiteSkiff\Drive\WebClient::enabled() ) {
		require __DIR__ . '/client-view.php';
	}
	?>
	<?php if ( ! \SiteSkiff\Drive\Controller::configured() ) : ?>
		<?php if ( ! \SiteSkiff\Drive\WebClient::enabled() ) : ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Optional. Configure your own OAuth web client, Drive API and private configuration constants using docs/drive.md. Register this exact callback.' ) ); ?></p>
		<code><?php echo esc_html( \SiteSkiff\Drive\Controller::redirect() ); ?></code>
		<?php endif; ?>
	<?php else : ?>
		<p><?php echo esc_html( \SiteSkiff\Language::text( 'Only encrypted files are sent to your own Drive. Check available storage and keep local copies. Enable scheduled delivery separately after configuring Local schedules. Scheduled file and database exports open with the offline tool.' ) ); ?></p>
		<button data-cloud="connect"><?php echo esc_html( \SiteSkiff\Language::text( 'Connect Google Drive' ) ); ?></button>
		<?php if ( \SiteSkiff\Drive\WebClient::enabled() ) : ?>
			<button id="ssc-forget-client" data-cloud="forget" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Remove saved client' ) ); ?></button>
		<?php endif; ?>
		<div id="ssc-connected" hidden>
			<button data-cloud="upload"><?php echo esc_html( \SiteSkiff\Language::text( 'Queue ready package' ) ); ?></button>
			<button data-cloud="schedule"><?php echo esc_html( \SiteSkiff\Language::text( 'Enable scheduled delivery' ) ); ?></button>
			<?php if ( \SiteSkiff\Drive\WebClient::enabled() ) : ?>
				<label><input id="ssc-keep" type="checkbox"><?php echo esc_html( $siteskiff_tr( 'Keep the encrypted client after revoking Google access', 'احتفظ بإعداد التطبيق المشفّر بعد سحب إذن Google' ) ); ?></label>
			<?php endif; ?>
			<button data-cloud="disconnect"><?php echo esc_html( \SiteSkiff\Language::text( 'Revoke Google access' ) ); ?></button>
			<button data-cloud="forget"><?php echo esc_html( \SiteSkiff\Language::text( 'Disconnect locally' ) ); ?></button>
		</div>
		<p id="ssc-state" role="status"></p>
		<progress id="ssc-progress" max="1" hidden aria-label="<?php echo esc_attr( \SiteSkiff\Language::text( 'Drive progress' ) ); ?>"></progress>
		<button data-cloud="tick" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Continue queue' ) ); ?></button>
		<button data-cloud="drop" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Remove first queued copy' ) ); ?></button>
		<button id="ssc-stop" hidden><?php echo esc_html( \SiteSkiff\Language::text( 'Stop foreground work' ) ); ?></button>
		<div id="ssc-history"></div>
	<?php endif; ?>
	<button data-cloud="status"><?php echo esc_html( \SiteSkiff\Language::text( 'Refresh' ) ); ?></button>
	<p id="ssc-error" role="alert"></p>
	</section>
	<section><h3><?php echo esc_html( $siteskiff_tr( 'Recovery key', 'مفتاح الاسترجاع' ) ); ?></h3>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Save the private recovery key somewhere separate first. Only the public line is needed to encrypt. Losing the private key makes a sealed copy unrecoverable. Keep your original backup.' ) ); ?></p>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" id="ssc-form">
		<input type="hidden" name="action" value="siteskiff_seal">
		<?php wp_nonce_field( 'siteskiff_seal' ); ?>
		<button name="mode" value="key" formnovalidate><?php echo esc_html( \SiteSkiff\Language::text( 'Download a new recovery key' ) ); ?></button>
		<p><label><?php echo esc_html( \SiteSkiff\Language::text( 'Public key · second line of the downloaded key file' ) ); ?>
			<input name="recipient" id="ssc-recipient" type="text" required autocomplete="off" spellcheck="false" pattern="SSK-PUBLIC-1\.[A-Za-z0-9+/]{43}=" placeholder="SSK-PUBLIC-1.…">
		</label></p>
		<input type="hidden" name="package" id="ssc-package">
		<button id="ssc-download" name="mode" value="seal" disabled><?php echo esc_html( \SiteSkiff\Language::text( 'Download encrypted .ssx' ) ); ?></button>
	</form>
	<p id="ssc-ready" role="status"></p>
	</section>
	</div>
	<?php endif; ?>
</details>
