import json
from pathlib import Path
import subprocess
import tempfile
from batch import batch


def execute(args, **options):
    if '--user=2' in args:
        raise subprocess.TimeoutExpired(args, 90)
    return subprocess.CompletedProcess(args, 0, json.dumps({
        'roots': 12, 'tables': 5, 'db_estimated_bytes': None, 'free_bytes': 200000,
        'blockers': [], 'other': 'sensitive'
    }))


with tempfile.TemporaryDirectory() as folder:
    root = Path(folder).resolve()
    (root / 'wp-load.php').touch()
    inventory = {'first': {'path': str(root), 'user': 1},
                 'timeout': {'path': str(root), 'user': 2},
                 'invalid': {'path': str(root), 'user': '--other'},
                 'last': {'path': str(root), 'user': 3}}
    result = batch(inventory, execute)
    if ('sensitive' in str(result) or str(root) in str(result) or
            [r['status'] for r in result.values()] != ['review', 'timeout', 'unavailable', 'review']):
        raise AssertionError('Unexpected batch output')
    print('PASS isolated WP-CLI plans with restricted output')
