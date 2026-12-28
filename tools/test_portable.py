"""Cross-runtime transport and negative tests for the PHP portable fixture."""
import json
from pathlib import Path
import tempfile
import unittest
import zipfile

from portable import compare, inspect, write


class Portable(unittest.TestCase):
    old = 'fixture-1.ssk.zip'
    new = 'fixture-2.ssk.zip'

    def test_transport(self):
        with tempfile.TemporaryDirectory() as tmp:
            parts = Path(tmp) / 'parts'
            streams = Path(tmp) / 'streams'
            result = write(self.old, parts, True)
            self.assertEqual((result['parts'], result['files'], result['rows']), (3, 2, 1))
            self.assertEqual(write(parts, streams, False), result)
            with zipfile.ZipFile(self.old) as archive:
                self.assertEqual(archive.read('parts/000001.bin') + archive.read('parts/000002.bin'),
                                 (streams / 'files.ssk').read_bytes())
                self.assertEqual(archive.read('parts/000003.bin'), (streams / 'database.ssdb').read_bytes())
            with self.assertRaises(FileExistsError):
                write(self.old, streams, False)
            self.assertEqual(compare(parts, self.new), {
                'added': ['uploads/2.txt'], 'removed': ['uploads/1.txt'],
                'modified': ['uploads/test.mp4'], 'row_counts': {'wp_posts': [1, 2]},
            })

    def test_integrity(self):
        with tempfile.TemporaryDirectory() as tmp:
            parts = Path(tmp) / 'parts'
            output = Path(tmp) / 'bad'
            write(self.old, parts, True)
            path = parts / 'manifest.json'
            raw = path.read_bytes()
            for key, bad in [('offset', 2), ('ordinal', 5), ('stream', 'database'),
                             ('bytes', 1), ('sha256', 'a' * 64)]:
                m = json.loads(raw)
                m['parts'][0][key] = bad
                path.write_text(json.dumps(m))
                with self.assertRaises(ValueError):
                    inspect(parts)
            for field in ('sha256', 'records_sha256', 'rows'):
                m = json.loads(raw)
                m['streams']['database'][field] = {}
                path.write_text(json.dumps(m))
                with self.assertRaises(ValueError):
                    inspect(parts)
            path.write_bytes(raw)
            part = parts / 'parts/000003.bin'
            part.write_bytes(b'x' * part.stat().st_size)
            with self.assertRaises(ValueError):
                write(parts, output, False)
            self.assertFalse(output.exists())
            part.unlink()
            with self.assertRaises(ValueError):
                inspect(parts)

    def test_extra_member(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp) / 'extra.zip'
            target.write_bytes(Path(self.old).read_bytes())
            with zipfile.ZipFile(target, 'a') as z:
                z.writestr('other', b'')
            with self.assertRaises(ValueError):
                inspect(target)


if __name__ == '__main__':
    unittest.main()
