# Local scheduling and read-only planning

## Schedule private copies

Open **Tools → SiteSkiff → Local schedules**. The two opt-in schedules operate independently per administrator. Files include installed plugins, themes and local monthly upload folders. Database captures all eligible InnoDB tables. These produce separate .ssk and .ssdb exports. The restore lab accepts a portable .ssk.zip only.

Choose a time, daily or a weekday, review the site timezone, select enable, confirm private handling and save. Use a private persistent SITESKIFF_STORAGE_DIR outside the web root. Host temp storage can disappear. Local history stays plaintext. Opt in separately to [encrypted Drive delivery](drive.md) after verifying independent recovery. Disabling stops future events and retains existing history. Recheck settings after deactivation, permission changes, timezone changes or restoring a site.

The first valid minute in a daylight-saving gap is used. A repeated time runs once. Missed slots collapse into one execution. The schedule stores the zone at save time. A delayed or missing event is indicated locally and two elapsed slots raise a warning. WP-Cron depends on visits or a host trigger. Files can span multiple cron calls. The database needs one uninterrupted session. The runner rechecks the scheduled owner's privileges and avoids starting work during a reserved restore.

History is stored in a separate private slot per recipe. Use Download to verify the stored digest and retrieve a copy. Pin keeps an export outside automatic rotation. Successful replacements retain the newest entry in each of the last seven represented dates, four ISO weeks and three calendar months, plus pinned copies. A failed run never triggers pruning. Monitor disk space, particularly with many pins. Verify downloaded files independently. Disabling or uninstalling does not erase private history.

## Batch planning

Use Python 3.10+, WP-CLI on PATH and a private JSON inventory maintained by the operator. Only list trusted local WordPress installations. Normal WP-CLI bootstrap loads site code. Use positive admin user IDs. The tool accepts no shell commands and runs the fixed read-only SiteSkiff plan for each site.

```json
{
  "demo_a": {"path": "/srv/wordpress/demo-a", "user": 1},
  "demo_b": {"path": "/srv/wordpress/demo-b", "user": 2}
}
```

```sh
python3 tools/batch.py private-inventory.json
```

A timeout or bad path affects one entry. Output contains site labels, status and aggregate counts. Review means human inspection is still needed. Exit code 1 signals a blocked or unavailable site, and 2 an invalid inventory. No upload or restore is started. Keep inventories and raw output out of version control.
