# Encrypted backups and Google Drive

**Experimental. Use synthetic data and a separate test account.** The [live trial](round-22.md) covered one authorized installation. Check compatibility on your own host. Normal portable exports, direct transfers at rest, local schedules and extracted inspection streams remain plaintext. SiteSkiff charges no fee and does not provision billing or storage.

## Keep a recovery key independently

Use 64-bit PHP 8.2+ with sodium. Work in a private directory on a filesystem supporting hard links. Use fresh output names. The offline utility loads siteskiff/src/Crypto/Envelope.php and siteskiff/src/StreamWriter.php from this checkout. Keep the CLI and both files together with their relative paths. It does not load WordPress or require Google.

~~~sh
umask 077
php tools/ssx.php keygen recovery.key > recipient.txt
php tools/ssx.php public recovery.key
php tools/ssx.php seal recipient.txt backup.ssk.zip backup.ssx
php tools/ssx.php open recovery.key backup.ssx recovered.ssk.zip
python3 tools/portable.py recovered.ssk.zip
~~~

Store the private recovery.key offline in two independent safe locations. Share only the SSK-PUBLIC-1 line with your own sender. Losing the original private key is permanent. A new key will not open old copies. Keep the old keys for as long as their backups exist. Test a complete recovery before enabling any automated delivery.

As an alternative on a trusted HTTPS installation, open **SiteSkiff → Google Drive → Encrypted backups** and download a recovery key. The server generates the key for this response. Save the file, then copy **only its second line** into the public key field. The first line must stay private. Finish a portable package and refresh. Choose **Download encrypted .ssx**. Verify your saved file offline before discarding the original. Download encryption streams in a single request without HTTP range resume.

To inspect a sealed portable package, upload it under **Import a backup**. Choose the matching key file and unlock only on a trusted HTTPS machine. This transmits the private key to that WordPress process for the request. To keep it off the server, use the offline tool first and upload the recovered ZIP. Authenticated decryption completes in private storage before normal inspection. Keep room for the encrypted file, decrypted ZIP and extracted streams. Interrupted requests can leave temporary files until retry, discard or expiry. Nothing is applied automatically. [Selective restore](restore.md) remains a separate isolated procedure.

## Optional Google Drive setup

1. Enable the Drive API in your own Google Cloud test project. Configure the consent screen and test user. Create a Web application OAuth client. Register the exact HTTPS callback displayed on the dashboard, including the action query. Use the standard WordPress admin path. Keep access logs and HTTP debugging private.
2. Choose **one** configuration method. Use a dedicated project, stable address, HTTPS and native PHP Sodium. Keep the client file, recovery key and all tokens out of support messages.

### Administrator Web client import

Create a persistent directory owned by PHP with mode 0700 outside every served directory and export. Provide its absolute canonical path without a trailing slash in private WordPress configuration, before loading WordPress. Replace the example path.

~~~php
define( 'SITESKIFF_DRIVE_HOME', '/private/path/to/drive' );
~~~

Leave the three configuration constants below undefined. In **SiteSkiff → Google Drive → Encrypted backups**, use **Google OAuth client JSON** and **Save test client**. Download a fresh Web application JSON after registering the exact redirect URI. The upload is limited to 16 KiB. Desktop clients and mismatched callbacks are rejected. The file passes through PHP temporary storage. Only the ID and secret are kept in the encrypted per-site, per-administrator record. The supplied endpoints are ignored. The installation salts protect this record. Disconnect before moving the directory, rotating salts or changing the site address. **Remove saved client** clears a pending local setup. Continue with authorization below.

### Configuration constants

Generate a separate 32-byte random state key once, for example with the command below. Put the three values in private site configuration, outside version control and exports. The key is 64 lowercase hexadecimal characters. The example values are placeholders.

~~~sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
~~~

~~~php
define( 'SITESKIFF_DRIVE_ID', 'YOUR_WEB_CLIENT_ID' );
define( 'SITESKIFF_DRIVE_SECRET', 'YOUR_WEB_CLIENT_SECRET' );
define( 'SITESKIFF_DRIVE_KEY', 'YOUR_PRIVATE_64_HEX_CHARACTERS' );
~~~

### Authorize and use

3. Use persistent private storage and a stable WordPress address. Open the panel, select **Connect Google Drive**, consent and return as the same administrator. Use the original Google account for reconnection. OAuth uses drive.file, a session-bound one-time state, PKCE and offline consent. Google testing grants can expire. Reconnect if prompted. Avoid changing the WordPress address, salts, PHP user, storage path or Drive key before disconnecting. These changes can orphan state.
4. Enter a tested public recovery key. **Queue ready package** seals the administrator's ready portable export in a separate private file. Check the verified entry after delivery. Pick **Receive in inbox** on that installation to fetch a portable item. Re-select it after interruption to resume. On a new installation without that history, download the .ssx file from Drive manually and use the inbox.
5. For scheduled copies, independently configure [Local schedules](automation.md). Then enable scheduled delivery with the public recovery key. The next eligible local exports are encrypted for this recipient and queued. Scheduled files and database jobs are separate streams. Download them from Drive, open offline to .ssk or .ssdb respectively and run tools/snapshot.py or tools/database.py. Only combined portable packages can be inspected in the WordPress inbox.
6. Disable scheduled delivery to stop new copies. Current queue work remains. **Revoke Google access** requests remote revocation and removes local credentials on success. Revocation may affect other clients of the same project. **Disconnect locally** removes local credentials only. Review app access manually in the Google account. Encrypted queue files and delivery receipts stay private. Removing a queued copy leaves local history and remote files untouched.

## Delivery and failure behavior

- The copy queue is isolated per WordPress administrator and site. Up to eight encrypted files may wait. A random folder identity separates each connection under SiteSkiff / site ID / UTC year / month. Folder and file IDs are preallocated and persisted. A different connection can create another root with the same display name.
- The provider upload session and credentials live in authenticated encrypted state. A fresh session checks available quota first. Uploads use 4 MiB requests and a durable probe flag before network writes. After interruption the next worker queries the confirmed range. Expired sessions check the preallocated file ID before retry. The file must match the expected parent, size and SHA-256 before marking it verified. An unavailable digest stops confirmation.
- Continue in the foreground or leave the queue to WP-Cron. A busy local publication retries handoff up to four times. A transient transfer error backs off with jitter and honors numeric Retry-After up to one day. Six consecutive transient failures stop automatic work. Quota, integrity and authorization errors require operator attention. Review status, fix the cause, wait until the retry time and continue. A blocked first item holds later deliveries. Retain the original if a handoff failed or the queue filled.
- The latest 100 verified receipts are kept locally. There is no remote deletion or cloud retention automation. Monitor capacity. Cron needs site traffic or a host scheduler. Sealing a queued object and inspecting a received one each need sufficient single-request time. Inbox size limit is 64 GiB including envelope overhead. File I/O, API quotas and host restrictions can limit real sizes.
- The format starts with SSX1 plus CRLF, an 80-byte sodium sealed stream key and a 24-byte secretstream header. The complete prefix is associated data for each XChaCha20-Poly1305 record. A four-byte big-endian length precedes each ciphertext. Ordinary plaintext records are 1 MiB. A final record is mandatory, with no trailing bytes. The recipient public key permits encryption by anyone. Only process packages from sources you trust.

References include [OAuth web flow](https://developers.google.com/identity/protocols/oauth2/web-server), [resumable Drive uploads](https://developers.google.com/workspace/drive/api/guides/manage-uploads), [file metadata](https://developers.google.com/workspace/drive/api/reference/rest/v3/files), [sealed boxes](https://doc.libsodium.org/public-key_cryptography/sealed_boxes) and [secretstream](https://doc.libsodium.org/secret-key_cryptography/secretstream).

### Disconnect and resume

In Web client mode the default is to remove the saved client after disconnection or successful revocation. To keep the encrypted app settings only, check **Keep the encrypted client** before revoking. The next connection still requires fresh consent. Disconnect clears the local session URI, cached offset, pending consent and retry timer. It keeps the encrypted queue entries and account binding. Reconnect the original account before resuming. The client verifies an already completed remote object first. Authorization requires a WordPress session and the dedicated drive.file scope. Local removal alone does not revoke Google access. Reauthorization requires fresh user consent.
