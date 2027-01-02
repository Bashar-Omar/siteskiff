"""Produce an internal Plugin Check ZIP only. Never submit or publish from this tool."""
from argparse import ArgumentParser
from hashlib import sha256
from pathlib import Path
import re
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / 'siteskiff'
ENTRY = 'siteskiff/siteskiff.php'
GITHUB_ONLY = {
    'siteskiff/src/PluginDetails.php', 'siteskiff/details.css',
    'siteskiff/assets/workspace.jpg', 'siteskiff/assets/scope.jpg',
}
LINES = (
    ' * Update URI: https://github.com/Bashar-Omar/siteskiff',
    "\trequire_once __DIR__ . '/src/PluginDetails.php';",
    '\t\tPluginDetails::register( __FILE__ );',
)


def profile(header):
    for line in LINES:
        if header.count(line + '\n') != 1:
            raise ValueError('Distribution hooks changed. Review the directory profile.')
        header = header.replace(line + '\n', '')
    if re.search(r'Update URI:|PluginDetails', header, re.I):
        raise ValueError('GitHub metadata is still active')
    return header.encode('utf8')


def build(output):
    if output.resolve().is_relative_to(ROOT):
        raise ValueError('Keep preflight files outside the repository and the public website')
    header = (ROOT / ENTRY).read_text(encoding='utf8')
    version = re.search(r'(?m)^ \* Version: ([0-9a-z.-]+)$', header).group(1)
    readme = (PLUGIN / 'readme.txt').read_text(encoding='utf8')
    if f'Stable tag: {version}\n' not in readme:
        raise ValueError('Version and readme mismatch')
    source = ROOT / 'website' / 'dist' / 'downloads' / f'siteskiff-{version}.zip'
    files = {}
    for path in PLUGIN.rglob('*'):
        if path.is_symlink() or path.name.startswith('.'):
            raise ValueError('Unexpected path in plugin source')
        if path.is_file():
            files[path.relative_to(ROOT).as_posix()] = path.read_bytes()
    with ZipFile(source) as archive:
        if sorted(archive.namelist()) != sorted(files) or not GITHUB_ONLY <= files.keys():
            raise ValueError('Rebuild website and verify distribution inventory')
        if any(archive.read(name) != data for name, data in files.items()):
            raise ValueError('Stale installation ZIP')
    files[ENTRY] = profile(header)
    for name in GITHUB_ONLY:
        del files[name]
    output.mkdir(parents=True, exist_ok=True)
    dest = output / f'siteskiff-{version}-preflight.zip'
    with ZipFile(dest, 'x') as archive:
        for name, data in sorted(files.items()):
            entry = ZipInfo(name)
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, data, ZIP_DEFLATED, compresslevel=9)
    with ZipFile(dest) as archive:
        if archive.testzip() or any(archive.read(k) != v for k, v in files.items()):
            raise ValueError('Preflight archive integrity failed')
    print('Internal test only. Do not submit or install on a public site.')
    print(sha256(dest.read_bytes()).hexdigest(), dest.name)


if __name__ == '__main__':
    parser = ArgumentParser(description=__doc__)
    parser.add_argument('output', type=Path, help='new private output folder outside this checkout')
    build(parser.parse_args().output)
