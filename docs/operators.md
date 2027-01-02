# Optional operator tools

Run from a trusted local checkout on a private computer. These Python 3.10+ tools are separate from the WordPress installer. Use synthetic data and a dedicated private storage account. No provider is connected by default.

## Encrypted off-site copies

First generate and test a [sealed backup](drive.md). Choose a private, existing destination directory or bucket prefix. Use a fresh local receipt file and a trusted JSON configuration outside source control. Each line below is an independent example.

~~~json
{"type":"s3","bucket":"my-private-lab","prefix":"siteskiff/site-one","region":"eu-west-1"}
{"type":"sftp","host":"files.example","port":22,"user":"backup","directory":"/private/site-one","known_hosts":"/home/operator/.ssh/siteskiff_hosts"}
{"type":"webdav","endpoint":"https://storage.example/private/site-one"}
~~~

~~~sh
python3 tools/remote.py send destination.json backup.ssx receipt.json
python3 tools/remote.py fetch destination.json recovered.ssx receipt.json
php tools/ssx.php open recovery.key recovered.ssx recovered.ssk.zip
~~~

The sender uses a random object name and reads the remote copy back completely. Local receipt publication follows matching size and SHA-256. Keep the receipt with a separate recovery record. The SSX1 prefix is a guard against accidental uploads. It cannot prove encryption, authenticity or recoverability. Test recovery separately. Retrieval uses a fresh path on a filesystem supporting hard links. Plan for readback traffic and temporary disk space. A failed operation can leave an unconfirmed remote object, and no remote deletion occurs.

- S3 uses an optional recent boto3 installation and its credential chain. Grant access only to the private prefix. An optional endpoint field must be an HTTPS origin. The provider must support conditional PutObject with IfNoneMatch and subsequent GetObject. Single PUT up to 5 GB. No multipart resume.
- SFTP uses the local OpenSSH client on Unix, batch mode and an agent or default identity. Establish the server key through a trusted independent channel and store only the approved entry in the dedicated known_hosts file. No first-use acceptance. Use an absolute file path without spaces and ensure correct nonstandard-port notation. The private server should enforce quotas and deny overwrite. OpenSSH downloads require temporary disk room.
- WebDAV uses the SITESKIFF_DAV_USER and SITESKIFF_DAV_PASSWORD environment variables. Supply them from local secret storage. HTTPS only, optional ca_file for a trusted private CA. No redirects. PUT must support If-None-Match and GET must return the original bytes.
- Revoke the provider credentials and remove local grants when finished. SiteSkiff does not issue credentials, sign up for subscriptions or configure provider billing. These adapters are manual and independent from the Drive queue.

## Local assistant access

Install the optional official Python MCP SDK in a dedicated environment. Configure the operator-owned client to run the following example over stdio, using absolute trusted paths and an administrator ID. A working wp executable is required on PATH.

~~~sh
python3 tools/assistant_server.py --path /srv/lab/wordpress --user 1 --allow progress --allow recovery
~~~

Only the selected tools appear. Choose storage, progress or recovery. No site, command, target, approval or credential arguments are accepted from the model. Output contains only selected booleans, numbers and known phase names. The process never listens on a network port. Stop it and remove its client configuration to revoke access. The local operating-system account already has WP-CLI authority. Treat the site code, executable and operator configuration as trusted. Avoid giving a model shell access.

## Recovery audit

Use python3 tools/remote.py audit CONFIG RECEIPT to perform an independent, full download and digest verification in a temporary directory. The command retains no downloaded archive and does not test the private recovery key. Provide the original private receipt from a trusted source. Budget local space for the full download. To test decryption, fetch into a fresh private path and use the offline SSX reader.

SFTP configurations can specify identity_file as an absolute path to a private operator-owned key with no group or other permissions. The pinned known_hosts file is still required. S3 configurations can specify ca_file for a dedicated private CA certificate. Certificate and hostname verification remain enabled. Run against private test storage. A signed-in session with write access is unnecessary for audit or fetch.

## Local prerequisites

SiteSkiff → System → Host requirements and wp siteskiff doctor report prerequisites for snapshots, portable packages, archive uploads, receiving transfers, encrypted downloads, Drive and selective CLI recovery. These checks do not contact a remote peer or provider. A pass does not guarantee that a token works, a network route resolves, storage fits or a restore is safe. The existing private storage probe checks a write and read under a lock. A busy job can temporarily prevent it.

The optional requirements capability on tools/assistant_server.py returns only the seven Boolean outcomes. Add requirements to the operator's explicit --allow list to expose it. Remove it and restart the local bridge to revoke access. No job, approval token, path, domain, recovery key, credential, table, log or customer record is returned.

## Hosting checks

Run the doctor in the dashboard and in WP-CLI. PHP extensions can differ across runtimes. WordPress compatibility functions alone do not enable native Sodium in this plugin. A successful one-off CLI encryption test does not enable the browser feature. Confirm the effective PHP configuration with the host before making any account-wide changes.

Browser uploads use the smaller of 1 MiB or the WordPress limit minus 8 KiB. At least 16 KiB must remain. For manual continuation of a peer transfer the previously recorded 1 MiB part size remains in force. Server-side transfer is independent of the browser upload limit.
