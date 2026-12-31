import hashlib
import json
from pathlib import Path
import tempfile
import unittest
import warnings
from zipfile import BadZipFile, ZipFile, ZipInfo
from check_plugin_zip import check_plugin_zip
from verify_components import verify


class ComponentFixture(unittest.TestCase):
    def check(self, payload=b"sample", name="themes/demo/style.css", extra=False):
        with tempfile.TemporaryDirectory() as root:
            path = Path(root) / "fixture.zip"
            with ZipFile(path, "w") as archive:
                archive.writestr(name, payload)
                if extra:
                    archive.writestr("plugins/unlisted.txt", b"extra")
                archive.writestr("manifest.json", json.dumps({
                    "format": "siteskiff-components/0",
                    "skipped": 0,
                    "sha256": {name: hashlib.sha256(b"sample").hexdigest()},
                }))
            return verify(path)

    def test_valid(self):
        self.assertEqual(self.check()["verified_files"], 1)

    def test_changed(self):
        with self.assertRaises(ValueError):
            self.check(b"change")

    def test_path(self):
        with self.assertRaises(ValueError):
            self.check(name="themes/../other.txt")

    def test_inventory(self):
        with self.assertRaises(ValueError):
            self.check(extra=True)


class PluginZipFixture(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.source = Path(temp.name) / "siteskiff"
        self.archive = Path(temp.name) / "plugin.zip"
        self.files = {"siteskiff/siteskiff.php": b"<?php", "siteskiff/src/demo.php": b"x" * 70000}
        for name, data in self.files.items():
            path = Path(temp.name) / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)

    def check(self, entries):
        with ZipFile(self.archive, "w") as archive:
            for name, data in entries.items():
                archive.writestr(name, data)
        return check_plugin_zip(self.archive, self.source)

    def test_valid_with_or_without_directory_records(self):
        self.assertEqual(self.check(self.files), 2)
        self.assertEqual(self.check({"siteskiff/": b"", "siteskiff/src/": b"", **self.files}), 2)

    def test_repository_zip_and_flat_zip(self):
        for prefix in ("siteskiff-main/siteskiff/", ""):
            with self.subTest(prefix=prefix), self.assertRaisesRegex(ValueError, "inner siteskiff"):
                self.check({prefix + "siteskiff.php": b"<?php"})

    def test_missing_file(self):
        with self.assertRaisesRegex(ValueError, "Missing plugin file"):
            self.check({"siteskiff/siteskiff.php": b"<?php"})

    def test_unexpected_file(self):
        with self.assertRaisesRegex(ValueError, "Unexpected"):
            self.check({**self.files, "tools/test_verifier.py": b"sample"})

    def test_same_size_edit_in_second_chunk(self):
        with self.assertRaisesRegex(ValueError, "contents differ"):
            self.check({**self.files, "siteskiff/src/demo.php": b"x" * 69999 + b"y"})

    def test_symlink_in_place_of_file(self):
        link = ZipInfo("siteskiff/siteskiff.php")
        link.create_system = 3
        link.external_attr = 0o120777 << 16
        with self.assertRaisesRegex(ValueError, "Unexpected"):
            self.check({link: b"<?php", "siteskiff/src/demo.php": self.files["siteskiff/src/demo.php"]})

    def test_duplicate_entry(self):
        self.check(self.files)
        with warnings.catch_warnings(), ZipFile(self.archive, "a") as archive:
            warnings.filterwarnings("ignore", "Duplicate name:", UserWarning)
            archive.writestr("siteskiff/siteskiff.php", b"<?php")
        with self.assertRaisesRegex(ValueError, "Duplicate"):
            check_plugin_zip(self.archive, self.source)

    def test_truncated_zip(self):
        self.archive.write_bytes(b"PK")
        with self.assertRaises(BadZipFile):
            check_plugin_zip(self.archive, self.source)


if __name__ == "__main__":
    unittest.main()
