<?php
defined( 'ABSPATH' ) || exit;

use SiteSkiff\Language;
use SiteSkiff\Drive\{Controller, WebClient};

$siteskiff_messages = array(
	'saved'    => 'Client saved. Connect Google Drive with your test account.',
	'callback' => 'Add the exact redirect below in Google Cloud. Download a fresh Web application JSON and retry.',
	'client'   => 'Select a Google Web application client JSON file under 16 KiB.',
	'occupied' => 'A client is already saved. Disconnect it before replacing it.',
	'settings' => 'Check the private folder, PHP Sodium and HTTPS, then refresh.',
);
$siteskiff_notice = \SiteSkiff\AdminRequest::queryKey( 'client_setup' );
if ( isset( $siteskiff_messages[ $siteskiff_notice ] ) ) : ?>
	<p role="<?php echo 'saved' === $siteskiff_notice ? 'status' : 'alert'; ?>"><?php echo esc_html( Language::text( $siteskiff_messages[ $siteskiff_notice ] ) ); ?></p>
<?php endif; ?>
<?php if ( ! Controller::configured() ) : ?>
	<p><?php echo esc_html( Language::text( 'Register this exact redirect URI on a dedicated Google Web application client.' ) ); ?></p>
	<code dir="ltr" style="overflow-wrap:anywhere"><?php echo esc_html( Controller::redirect() ); ?></code>
	<?php if ( is_ssl() && extension_loaded( 'sodium' ) ) : ?>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="siteskiff_drive_client">
		<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo (int) WebClient::MAX_BYTES; ?>">
		<?php wp_nonce_field( 'siteskiff_drive_client' ); ?>
		<p><label><?php echo esc_html( Language::text( 'Google OAuth client JSON' ) ); ?>
			<input type="file" name="client" id="ssc-client" accept=".json,application/json" aria-describedby="ssc-privacy" required>
		</label></p>
		<p id="ssc-privacy"><?php echo esc_html( Language::text( 'The file goes to this server. Only the client ID and secret are saved in your encrypted private folder. Disconnect to remove them.' ) ); ?></p>
		<button type="submit" id="ssc-save-client"><?php echo esc_html( Language::text( 'Save test client' ) ); ?></button>
	</form>
	<?php endif; ?>
<?php endif; ?>
