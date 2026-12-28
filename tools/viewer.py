"""Generate a local, offline inventory from a verified portable backup."""
import argparse
from html import escape
import os
from pathlib import Path
from portable import inspect


def create(source, output):
    files, tables = inspect(source, diff=True)
    fd = os.open(output, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
    with os.fdopen(fd, 'w', encoding='utf8') as out:
        out.write("""<!doctype html><html lang="en"><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'">
<title>SiteSkiff · Private inventory</title>
<style>body{max-width:960px;margin:3rem auto;padding:0 1rem;color:#123d36;font:16px/1.6 system-ui}
header{padding:2rem;background:#103d36;color:#e6f7ed;border-radius:1rem}table{width:100%;table-layout:fixed}
td,th{padding:.6rem;text-align:left;border-bottom:1px solid #c8dcd4;overflow-wrap:anywhere}
td+td{font:13px monospace}summary{cursor:pointer;font-weight:bold;margin:1.5rem 0}</style>
<header>SiteSkiff · Private inventory<h1>Verified package</h1>""")
        out.write(f'{len(files)} files · {len(tables)} tables · {sum(tables.values())} rows</header>')
        for label, column, entries in [('Database', 'Rows', tables), ('Content', 'SHA-256', files)]:
            out.write(f'<details open><summary>{label}</summary><table><tr><th>Name</th><th>{column}</th></tr>')
            for key, value in sorted(entries.items()):
                out.write(f'<tr><td><bdi>{escape(key)}</bdi></td><td>{escape(str(value))}</td></tr>')
            out.write('</table></details>')
        out.write('</html>')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('source', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    create(args.source, args.output)
