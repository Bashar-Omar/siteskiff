"""Compare an install ZIP with a clean local SiteSkiff source tree."""
import argparse
from pathlib import Path
from stat import S_IFDIR, S_IFREG, S_IFMT
from zipfile import BadZipFile, ZipFile


PLUGIN = Path(__file__).resolve().parents[1] / "siteskiff"
ENTRY = "siteskiff/siteskiff.php"


def check_plugin_zip(archive_path: Path, source: Path = PLUGIN) -> int:
    """Verify layout and file contents without extracting the archive."""
    files = {}
    directories = {"siteskiff/"}
    for path in source.rglob("*"):
        name = "siteskiff/" + path.relative_to(source).as_posix()
        if path.is_symlink():
            raise ValueError("Use a clean source directory without symlinks.")
        if path.is_dir():
            directories.add(name + "/")
        elif path.is_file():
            files[name] = path

    if ENTRY not in files:
        raise ValueError("The local copy is missing siteskiff/siteskiff.php.")

    with ZipFile(archive_path) as archive:
        if ENTRY not in archive.namelist():
            raise ValueError("Missing siteskiff/siteskiff.php. Package the inner siteskiff folder only.")
        seen = set()
        for item in archive.infolist():
            name = item.filename
            if name in seen:
                raise ValueError("Duplicate ZIP entry.")
            seen.add(name)
            kind = S_IFMT(item.external_attr >> 16) if item.create_system == 3 else 0
            if name in directories and kind in (0, S_IFDIR):
                continue
            if name not in files or kind not in (0, S_IFREG):
                raise ValueError("Unexpected ZIP entry. Rebuild from the plugin directory only.")
            path = files[name]
            if item.file_size != path.stat().st_size:
                raise ValueError(f"File size differs from the local copy: {name}")
            with archive.open(item) as zipped, path.open("rb") as local:
                while chunk := local.read(65536):
                    if zipped.read(len(chunk)) != chunk:
                        raise ValueError(f"File contents differ from the local copy: {name}")
                if zipped.read(1):
                    raise ValueError(f"Extra data in {name}")
        missing = files.keys() - seen
        if missing:
            raise ValueError(f"Missing plugin file: {min(missing)}")
    return len(files)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    args = parser.parse_args()
    try:
        count = check_plugin_zip(args.archive)
    except (OSError, BadZipFile, ValueError, RuntimeError) as exc:
        parser.exit(1, f"Plugin ZIP check failed: {exc}\n")
    print(f"OK: {count} plugin files match the local copy.")


if __name__ == "__main__":
    main()
