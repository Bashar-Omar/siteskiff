# File recovery points

In Tools → SiteSkiff complete a **File snapshot**, reload and open **Recovery history**. Save the point before discarding the ready export. For the next point, create a new snapshot and save it the same way. You can change selection. A later point represents exactly its own selected files. Removed or omitted files stay absent.

- Choose an independent base when changing policies. The first point and every seventeenth level start a new base automatically. A base allows pruning an old chain from its newest point back to its root. A referenced point is protected even if a stale page offers removal. No automatic deletion occurs.
- Choose **Rebuild .ssk** for any point. Use the existing offline converter to make a regular ZIP. Store a complete copy off-site. This history only reconstructs files. Database recovery uses separate exports.
- Enable scheduled history separately after configuring local file schedules. The normal full export and its retention continue. History reuses unchanged frames on disk after capture. Source scanning, full capture and verification still run. There is no claim of incremental database capture or reduced source I/O.
- On a disposable local, development or staging installation, enable the weekly drill. WP-Cron schedules the first run in five minutes. A drill actually reconstructs the latest file snapshot on private storage, checks the complete digest and decodes every file block, records elapsed milliseconds, then removes the temporary reconstruction. It does not boot a second site, exercise SQL recovery or overwrite WordPress. Use **Run drill** for a particular point. The latest report is also available via wp siteskiff history-status --user=ADMIN.

## Format and boundaries

The independent history slot uses version 1 vault state. Each record binds a random 32-hex identifier, parent, SHA-256 for the ordered map, data file and expected SSF1 output, sizes and original footer counts. The map contains one frame digest, space, decimal length and LF per line. A zero length references the same digest in the immediately preceding map. Other rows consume that many bytes sequentially from the current blocks file. The SSF1 magic is implicit. Omitting frames implements deletion. The footer is also a frame. Replay checks every ancestor and follows only its parent links. A stale head aborts a writer. Files sync before the atomic catalog checkpoint. Pruning detaches the leaf before removing its files.

One point is limited to 100,000 frames including the footer and the inbox decoder's file and byte limits. Index memory scales with frame count. Publication and reconstruction each require one request, sufficient temporary space and stable private storage. A killed process can leave unreferenced private files. Protect the entire vault from web access. Existing SSF1 files and previous export slots are unchanged.

## Before updating a component

On an isolated installation, enable **Protect my plugin and theme updates**. The current administrator's interactive WordPress upgrader must identify the installed component. A private component ZIP is captured and reread before installation. Skipped entries, unsupported paths, missing ZIP support or exceeding Quick ZIP limits stop that update. The existing 25 MiB total, 8 MiB per file and 12,000 file ceilings apply. The hook does not cover manual file replacement, core, database migrations, unattended updates or other administrators.

After installation, run the home, REST and login checks from Recovery history. A successful probe permits explicit removal of that copy. Otherwise keep it and investigate. An interrupted install may leave a permanently protected copy. Download the ZIP and verify independently. The component archive includes a manifest and logical roots. It is not a plugin installer. No automated downgrade occurs. A site that cannot load requires independent recovery access.
