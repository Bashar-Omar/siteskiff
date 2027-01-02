"""Make a private diagnostic build and reconcile every PHPCS exception to raw PCP evidence."""
from argparse import ArgumentParser
from collections import Counter
import csv
from hashlib import sha256
from io import BytesIO
import json
from pathlib import Path
import re
from zipfile import ZipFile, ZIP_DEFLATED

from directory import ROOT, ENTRY

RULE = re.compile(r'// phpcs:ignore ([\w.,]+) -- (\S.*)$')
HEADER = ('path', 'line', 'code', 'reason')


def diagnostic(path, dest):
    if dest.resolve().is_relative_to(ROOT):
        raise ValueError('Audit files must stay outside the repository')
    rows = []
    out = BytesIO()
    with ZipFile(path) as source, ZipFile(out, 'w') as copy:
        names = source.namelist()
        if len(names) != len(set(names)) or ENTRY not in names or b'Update URI:' in source.read(ENTRY):
            raise ValueError('Expected one directory preflight package')
        for item in source.infolist():
            name = item.filename
            if not name.startswith('siteskiff/') or '..' in name.split('/') or '\\' in name:
                raise ValueError('Invalid path')
            data = source.read(item)
            if name.endswith('.php'):
                lines = data.decode('utf8').split('\n')
                for index, line in enumerate(lines):
                    if 'phpcs:' not in line.lower() and '@codingstandards' not in line.lower():
                        continue
                    match = RULE.search(line)
                    if not match:
                        raise ValueError(f'Unscoped suppression in {name} line {index+1}')
                    before = line[:match.start()].rstrip()
                    target = index + 1 if before else index + 2
                    for code in match[1].split(','):
                        if code.count('.') < 3 or len(match[2]) < 12:
                            raise ValueError('Require an exact code and a rationale')
                        rows.append((name.split('/', 1)[1], target, code, match[2]))
                    lines[index] = before
                data = '\n'.join(lines).encode('utf8')
            copy.writestr(item, data, ZIP_DEFLATED, compresslevel=9)
    dest.mkdir(parents=True, exist_ok=False)
    audit = dest / 'diagnostic-only.zip'
    audit.write_bytes(out.getvalue())
    with (dest / 'exceptions.csv').open('w', encoding='utf8', newline='') as handle:
        csv.writer(handle).writerows([HEADER, *rows])
    sums = {p.name: sha256(p.read_bytes()).hexdigest() for p in (path, audit, dest / 'exceptions.csv')}
    (dest / 'checksums.json').write_text(json.dumps(sums, indent=2) + '\n')
    print(f'{len(rows)} rule locations. Scan both ZIPs with identical Plugin Check settings.')


def findings(path):
    result = []
    name = None
    passed = False
    for line in path.read_text(encoding='utf8').splitlines():
        if not line.strip():
            continue
        if line.startswith('FILE: '):
            name = line[6:].strip()
        elif name and line.startswith('['):
            for item in json.loads(line):
                result.append((name, item['line'], item['code']))
            name = None
        elif line == 'Success: Checks complete. No errors found.':
            passed = True
        else:
            raise ValueError('Unexpected Plugin Check output')
    if name or passed == bool(result):
        raise ValueError('Incomplete or contradictory report')
    return Counter(result)


def reconcile(register, raw, normal):
    with register.open(encoding='utf8') as handle:
        exceptions = Counter((r['path'], int(r['line']), r['code']) for r in csv.DictReader(handle))
    unfiltered, current = findings(raw), findings(normal)
    if current or not exceptions or unfiltered != exceptions:
        raise ValueError(f'Unresolved={current}, unexpected={unfiltered-exceptions}, stale={exceptions-unfiltered}')
    print(f'All {sum(exceptions.values())} raw diagnostics accounted for. Reviewer acceptance remains separate.')


if __name__ == '__main__':
    parser = ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest='action', required=True)
    create = commands.add_parser('prepare')
    create.add_argument('preflight', type=Path)
    create.add_argument('private_folder', type=Path)
    verify = commands.add_parser('compare')
    for field in ('register', 'raw', 'normal'):
        verify.add_argument(field, type=Path)
    args = parser.parse_args()
    if args.action == 'prepare':
        diagnostic(args.preflight, args.private_folder)
    else:
        reconcile(args.register, args.raw, args.normal)
