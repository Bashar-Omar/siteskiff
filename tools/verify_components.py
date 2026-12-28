"""Check SiteSkiff alpha ZIP integrity without extraction. No authenticity guarantee."""
import hashlib
import json
from pathlib import Path
import re
import sys
from zipfile import ZipFile, BadZipFile

MIB = 1024 * 1024


def require(condition, message):
    if not condition:
        raise ValueError(message)


def unique(pairs):
    obj = {}
    for key, value in pairs:
        require(key not in obj, "Repeated JSON property")
        obj[key] = value
    return obj


def verify(path):
    require(Path(path).stat().st_size <= 64 * MIB, "Not a small component export")
    with ZipFile(path) as archive:
        members = archive.infolist()
        names = {info.filename for info in members}
        require(2 <= len(members) <= 12001 and len(names) == len(members), "Unexpected or duplicate entries")
        require("manifest.json" in names, "Inventory missing")
        require(archive.getinfo("manifest.json").file_size <= 8 * MIB, "Inventory too large")
        manifest = json.loads(archive.read("manifest.json"), object_pairs_hook=unique)
        require(isinstance(manifest, dict) and manifest.get("format") == "siteskiff-components/0", "Unknown format")
        hashes = manifest.get("sha256")
        require(isinstance(hashes, dict) and set(hashes) == names - {"manifest.json"}, "Inventory mismatch")
        skips = manifest.get("skipped")
        require(type(skips) is int and skips >= 0, "Invalid skip counter")
        size = 0
        for name, digest in hashes.items():
            parts = name.split("/")
            require(parts[0] in {"plugins", "themes"} and len(parts) > 1, "Unexpected root")
            require(not re.search(r"[\\:\x00-\x1f]", name) and all(p and not p.startswith(".") for p in parts), "Invalid name")
            item = archive.getinfo(name)
            size += item.file_size
            require(item.file_size <= 8 * MIB and size <= 24 * MIB, "Entry exceeds lab bounds")
            require(hashlib.sha256(archive.read(item)).hexdigest() == digest, "Digest mismatch")
        return {"verified_files": len(hashes), "bytes": size, "skipped": skips}


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit("Usage: python3 verify_components.py siteskiff-components.zip")
    try:
        print(json.dumps(verify(sys.argv[1])))
    except (OSError, BadZipFile, ValueError, RuntimeError, EOFError, RecursionError) as error:
        sys.exit("Verification failed: " + str(error))
