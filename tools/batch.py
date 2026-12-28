"""Run the read-only SiteSkiff planner on an operator-owned local WP-CLI inventory."""
import argparse
import json
from pathlib import Path
import re
import subprocess


def plan(site, run=subprocess.run):
    try:
        if not isinstance(site, dict) or set(site) != {'path', 'user'}:
            raise ValueError()
        path = Path(site['path'])
        if not path.is_absolute() or path.resolve() != path or not (path / 'wp-load.php').is_file():
            raise ValueError()
        user = site['user']
        if type(user) is not int or user <= 0:
            raise ValueError()
        proc = run(['wp', '--path=' + str(path), '--user=' + str(user),
                    'siteskiff', 'plan', '--recipe=portable'], check=True, capture_output=True,
                   timeout=90, stdin=subprocess.DEVNULL)
        value = json.loads(proc.stdout)
        counts = {key: value[key] for key in ('roots', 'tables', 'db_estimated_bytes', 'free_bytes')}
        if not all(v is None or (type(v) is int and v >= 0) for v in counts.values()):
            raise ValueError()
        if not isinstance(value['blockers'], list):
            raise ValueError()
        return {'status': 'blocked' if value['blockers'] else 'review', **counts}
    except subprocess.TimeoutExpired:
        return {'status': 'timeout'}
    except (ValueError, OSError, KeyError, TypeError, subprocess.SubprocessError):
        return {'status': 'unavailable'}


def batch(sites, run=subprocess.run):
    if not isinstance(sites, dict) or not sites or not all(re.fullmatch('[A-Za-z0-9_-]{1,48}', k) for k in sites):
        raise ValueError('Use a JSON object keyed by local site labels.')
    return {label: plan(site, run) for label, site in sites.items()}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('inventory', type=Path)
    args = parser.parse_args()
    try:
        result = batch(json.loads(args.inventory.read_text(encoding='utf8')))
    except (ValueError, OSError):
        parser.exit(2, 'Invalid inventory. See docs/automation.md.\n')
    print(json.dumps(result))
    raise SystemExit(int(any(row['status'] != 'review' for row in result.values())))
