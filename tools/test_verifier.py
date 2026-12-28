import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from zipfile import ZipFile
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


if __name__ == "__main__":
    unittest.main()
