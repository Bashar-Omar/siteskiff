"""Verify or convert a trusted SiteSkiff SSF1 snapshot. Never extract site code."""
import argparse
from contextlib import nullcontext
import hashlib
import json
from pathlib import Path
import re
import tempfile
import unicodedata
import zipfile
import zlib

BLOCK = 1048576
MAGIC = b"SITESKIFF-FILES/1\n"


def require(ok, message):
    if not ok:
        raise ValueError(message)


def unique(pairs):
    require(len(dict(pairs)) == len(pairs), "Repeated key")
    return dict(pairs)


def exact(fp, size):
    data = fp.read(size)
    require(len(data) == size, "Truncated snapshot")
    return data


def frame(fp):
    length = int.from_bytes(exact(fp, 4), "big")
    require(6 <= length <= BLOCK + 65536, "Invalid frame length")
    digest = exact(fp, 32)
    body = exact(fp, length)
    require(hashlib.sha256(body).digest() == digest, "Frame hash mismatch")
    n = int.from_bytes(body[:4], "big")
    require(2 <= n <= length - 4, "Bad metadata length")
    meta = json.loads(body[4:4+n].decode("utf8"), object_pairs_hook=unique)
    require(isinstance(meta, dict), "Bad metadata type")
    return meta, body[4+n:]


def safe_name(name):
    require(isinstance(name, str) and len(name.encode("utf8")) <= 4096, "Bad path")
    pieces = name.split("/")
    require(len(pieces) >= 2 and pieces[0] in ("themes", "plugins", "uploads", "mu-plugins", "languages"), "Bad root")
    for part in pieces:
        require(part and not part.startswith(".") and not part.endswith((" ", ".")), "Unsafe name")
        require(not re.search(r'[<>:"\\|?*\x00-\x1f]', part), "Unsupported characters")
        require(not re.fullmatch(r"(con|nul|prn|aux|com[1-9]|lpt[1-9])(\..*)?", part, re.I), "Device name")
    return unicodedata.normalize("NFC", name).casefold()


def inflate(data, codec, size):
    if codec == "deflate":
        decoder = zlib.decompressobj(-15)
        data = decoder.decompress(data, size + 1)
        require(decoder.eof and not decoder.unused_data and not decoder.unconsumed_tail, "Bad compressed stream")
    else:
        require(codec == "store", "Unknown codec")
    require(len(data) == size, "Bad decoded length")
    return data


def inspect(source, archive=None, listing=False, on_file=None):
    seen, directories = set(), set()
    current = target = None
    offset = total = parts = 0
    with (nullcontext(source) if hasattr(source, "read") else Path(source).open("rb")) as fp:
        require(exact(fp, len(MAGIC)) == MAGIC, "Unsupported format")
        try:
            while True:
                m, data = frame(fp)
                if m.get("end") is True:
                    require(current is None and seen and not data and not fp.read(1), "Missing data or trailing bytes")
                    require((len(seen), total, parts) == (m["files"], m["bytes"], m["parts"]), "Footer mismatch")
                    return {k: m[k] for k in ("files", "bytes", "parts", "skipped")}
                name, size, position, raw = (m[k] for k in ("name", "size", "offset", "raw"))
                require(all(type(v) is int and v >= 0 for v in (size, position, raw)), "Invalid count")
                require(raw <= BLOCK and (raw or not size) and position + raw <= size, "Bad block")
                if current is None:
                    key = safe_name(name)
                    parents = [key[:i] for i, char in enumerate(key) if char == "/"]
                    require(key not in seen and key not in directories and seen.isdisjoint(parents), "Path collision")
                    seen.add(key)
                    directories.update(parents)
                    current = (name, size)
                    if on_file:
                        digest = hashlib.sha256()
                    if listing:
                        print(json.dumps({"name": name, "size": size}, ensure_ascii=False))
                    if archive:
                        target = archive.open(name, "w", force_zip64=True)
                require(current == (name, size) and position == offset, "Non-contiguous block")
                data = inflate(data, m["codec"], raw)
                if on_file:
                    digest.update(data)
                if target:
                    target.write(data)
                parts += 1
                offset += raw
                total += raw
                if offset == size:
                    if on_file:
                        on_file(name, digest.hexdigest())
                    if target:
                        target.close()
                    target = current = None
                    offset = 0
        finally:
            if target:
                target.close()


def convert(source, output):
    import os
    output = Path(output)
    require(not output.exists(), "Output already exists")
    with tempfile.TemporaryDirectory(dir=output.parent) as temp:
        path = Path(temp) / "result.zip"
        with zipfile.ZipFile(path, "x", allowZip64=True) as archive:
            result = inspect(source, archive)
        # Publish atomically without replacing any existing path.
        os.link(path, output)
        return result


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("snapshot", type=Path)
    group = cli.add_mutually_exclusive_group()
    group.add_argument("--list", action="store_true")
    group.add_argument("--zip", type=Path, help="Write a new ZIP on a filesystem supporting hard links")
    args = cli.parse_args()
    try:
        result = convert(args.snapshot, args.zip) if args.zip else inspect(args.snapshot, listing=args.list)
        print(json.dumps(result))
    except (OSError, ValueError, KeyError, TypeError, zlib.error, RecursionError, zipfile.BadZipFile) as error:
        cli.exit(1, f"Snapshot rejected: {error}\n")
