"""Verify trusted SiteSkiff portable archives offline. Never execute SQL or site code."""
import argparse
from contextlib import ExitStack
import hashlib
import io
import json
from pathlib import Path
import re
import shutil
import zipfile
import zlib

import database
import snapshot

PART = 4 * 1024 * 1024
MAX_PARTS = 32768
MANIFEST = 'manifest.json'
STREAMS = {'files': 'files.ssk', 'database': 'database.ssdb'}


def check(condition):
    if not condition:
        raise ValueError("Invalid portable package")


def part_name(number):
    return f"parts/{number:06d}.bin"


class Package:
    """Read only generated member names from a stored ZIP or a split directory."""

    def __init__(self, stack, source):
        self.source = Path(source)
        self.archive = None
        check(not self.source.is_symlink())
        if self.source.is_dir():
            folder = self.source / 'parts'
            check(not folder.is_symlink() and folder.is_dir())
            check({p.name for p in self.source.iterdir()} == {MANIFEST, 'parts'})
            self.names = {MANIFEST}
            for path in folder.iterdir():
                check(len(self.names) <= MAX_PARTS)
                self.names.add('parts/' + path.name)
        else:
            self.archive = stack.enter_context(zipfile.ZipFile(self.source))
            names = self.archive.namelist()
            check(2 < len(names) <= MAX_PARTS + 1)
            check(names == [part_name(i) for i in range(1, len(names))] + [MANIFEST])
            self.names = set(names)
        self.raw = self.read(MANIFEST, 8388608)
        m = self.manifest = json.loads(self.raw.decode('utf8'), object_pairs_hook=snapshot.unique)
        check(isinstance(m, dict) and m['format'] == 'siteskiff/1-alpha')
        check(m['consistency'] == 'best-effort' and re.fullmatch('[0-9a-f]{32}', m['snapshot']))
        check(m['core']['required'] == m['scope']['wordpress'])
        check(isinstance(m['parts'], list) and 2 <= len(m['parts']) <= MAX_PARTS)
        check(set(m['streams']) == set(STREAMS) and len(m['parts']) + 1 == len(self.names))
        self.by_stream = {s: [] for s in STREAMS}
        ordinal = 0
        for stream in STREAMS:
            size = m['streams'][stream]['bytes']
            check(type(size) is int and 0 < size <= MAX_PARTS * PART)
            for offset in range(0, size, PART):
                part = m['parts'][ordinal]
                ordinal += 1
                check(all(type(part[k]) is int for k in ('ordinal', 'offset', 'bytes')))
                check((part['ordinal'], part['stream'], part['offset'], part['bytes']) ==
                      (ordinal, stream, offset, min(PART, size - offset)))
                check(part_name(ordinal) in self.names)
                self.by_stream[stream].append(part)
        check(ordinal == len(m['parts']))

    def read(self, name, limit):
        if self.archive:
            info = self.archive.getinfo(name)
            check(info.compress_type == zipfile.ZIP_STORED and info.file_size <= limit)
            check(info.file_size == info.compress_size and not info.flag_bits & 1)
            return self.archive.read(info)
        path = self.source / name
        check(not path.is_symlink() and path.is_file() and path.stat().st_size <= limit)
        with path.open('rb') as f:
            data = f.read(limit + 1)
            check(len(data) <= limit)
            return data

    def chunks(self, stream, output, split):
        digest = hashlib.sha256()
        with ExitStack() as stack:
            dest = None
            if output and not split:
                dest = stack.enter_context((output / STREAMS[stream]).open('xb'))
            for part in self.by_stream[stream]:
                name = part_name(part['ordinal'])
                data = self.read(name, part['bytes'])
                check(len(data) == part['bytes'] and hashlib.sha256(data).hexdigest() == part['sha256'])
                digest.update(data)
                if dest:
                    dest.write(data)
                elif output:
                    (output / name).write_bytes(data)
                yield data
        check(digest.hexdigest() == self.manifest['streams'][stream]['sha256'])


class PartReader(io.RawIOBase):
    def __init__(self, chunks):
        self.chunks = chunks
        self.pending = memoryview(b'')

    def readable(self):
        return True

    def readinto(self, buffer):
        if not self.pending:
            self.pending = memoryview(next(self.chunks, b''))
        size = min(len(buffer), len(self.pending))
        buffer[:size] = self.pending[:size]
        self.pending = self.pending[size:]
        return size

    def close(self):
        self.chunks.close()
        super().close()


def inspect(source, output=None, split=False, diff=False):
    with ExitStack() as stack:
        package = Package(stack, source)
        m = package.manifest
        if output and split:
            (output / 'parts').mkdir(mode=0o700)
        files = {}
        include = m['scope']['include']
        check(database.names(include) and include)
        roots = set(include)

        def record(name, digest):
            components = name.split('/')
            check(components[0] in roots or '/'.join(components[:2]) in roots)
            if diff:
                files[name] = digest

        def reader(stream):
            return io.BufferedReader(PartReader(package.chunks(stream, output, split)))

        with reader('files') as fp:
            result = snapshot.inspect(fp, on_file=record)
        receipt = m['streams']['files']
        check(result['files'] == receipt['count'] and result['skipped'] == receipt['skipped'])
        with reader('database') as fp:
            counts, records_digest = database.verify(fp, details=True)
        receipt = m['streams']['database']
        check(counts == receipt['rows'] and list(counts) == m['scope']['tables'])
        check(records_digest == receipt['records_sha256'])
        if output:
            (output / MANIFEST).write_bytes(package.raw)
        report = {'files': result['files'], 'file_bytes': result['bytes'], 'tables': len(counts),
                  'rows': sum(counts.values()), 'parts': len(m['parts']), 'consistency': m['consistency']}
        return (files, counts) if diff else report


def write(source, destination, split):
    destination = Path(destination)
    # Claim an unused private directory. A manifest is written only after validation.
    destination.mkdir(mode=0o700)
    try:
        return inspect(source, destination, split)
    except BaseException:
        shutil.rmtree(destination)
        raise


def compare(old, new):
    before, rows_a = inspect(old, diff=True)
    after, rows_b = inspect(new, diff=True)
    return {
        'added': sorted(after.keys() - before.keys()),
        'removed': sorted(before.keys() - after.keys()),
        'modified': sorted(k for k in after.keys() & before.keys() if before[k] != after[k]),
        'row_counts': {key: [rows_a.get(key), rows_b.get(key)] for key in sorted(rows_a.keys() | rows_b.keys())
                       if rows_a.get(key) != rows_b.get(key)},
    }


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('source', type=Path)
    action = cli.add_mutually_exclusive_group()
    action.add_argument('--split', type=Path, help='Write verified numbered parts to a new directory')
    action.add_argument('--unpack', type=Path, help='Write the two verified streams to a new directory')
    action.add_argument('--diff', type=Path, help='Compare this package to a newer package')
    args = cli.parse_args()
    try:
        if args.diff:
            result = compare(args.source, args.diff)
        elif args.split or args.unpack:
            result = write(args.source, args.split or args.unpack, bool(args.split))
        else:
            result = inspect(args.source)
        print(json.dumps(result, ensure_ascii=True))
    except (OSError, ValueError, TypeError, KeyError, IndexError, RuntimeError, OverflowError,
            RecursionError, zipfile.BadZipFile, zlib.error):
        cli.exit(1, 'Package rejected or output unavailable. Use a trusted export and a new destination.\n')
