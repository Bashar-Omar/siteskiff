"""Cross-runtime integration with the SSF1 fixture emitted by tests/engine.php."""
import tempfile
import unittest
import zipfile
from pathlib import Path
from snapshot import convert, inspect, safe_name


class Capture(unittest.TestCase):
    def test_fixture(self):
        with tempfile.TemporaryDirectory() as root:
            dest = Path(root) / "out.zip"
            result = convert("fixture.ssk", dest)
            self.assertEqual((result["files"], result["parts"]), (653, 700))
            with zipfile.ZipFile(dest) as z:
                self.assertEqual(z.read("themes/example/صورة.txt").decode(), "أ" * 2000)
                self.assertEqual(z.read("themes/example/empty"), b"")
                self.assertNotIn("themes/example/.env", z.namelist())
                for i in range(650):
                    self.assertEqual(z.read(f"themes/example/file-{i}"), f"value-{i}".encode())
                with z.open("themes/example/movie.mp4") as stream:
                    for i in range(48):
                        self.assertEqual(stream.read(1048576), bytes([i])*1048576)
            with self.assertRaises(ValueError):
                convert("fixture.ssk", dest)

    def test_invalid(self):
        with open("fixture.ssk", "rb") as f:
            bad = bytearray(f.read(2097152))
        with tempfile.TemporaryDirectory() as root:
            path = Path(root) / "bad.ssk"
            path.write_bytes(bad)
            with self.assertRaises(ValueError):
                inspect(path)
            bad[48] ^= 1
            path.write_bytes(bad)
            with self.assertRaisesRegex(ValueError, "hash mismatch"):
                convert(path, Path(root) / "out.zip")
            self.assertFalse((Path(root) / "out.zip").exists())

    def test_invalid_names(self):
        for path in ("plugins/../config", "/etc", "themes/con.txt", "uploads/a\\b"):
            with self.assertRaises(ValueError):
                safe_name(path)


if __name__ == "__main__":
    unittest.main()
