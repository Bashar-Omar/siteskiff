"""Build the public pages and a reproducible WordPress installation zip."""
from hashlib import sha256
from pathlib import Path
import re
import shutil
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

from pages import Site

ROOT = Path(__file__).resolve().parent
PLUGIN = ROOT.parent / 'siteskiff'
OUT = ROOT / 'dist'


def package():
    header = (PLUGIN / 'siteskiff.php').read_text(encoding='utf8')
    version = re.search(r'(?m)^ \* Version: ([0-9a-z.-]+)$', header).group(1)
    dest = OUT / 'downloads' / f'siteskiff-{version}.zip'
    dest.parent.mkdir()
    with ZipFile(dest, 'w') as archive:
        for path in sorted(PLUGIN.rglob('*')):
            if path.is_symlink() or path.name.startswith('.'):
                raise ValueError(f'Unexpected installation path {path.name}')
            if path.is_dir():
                continue
            assets = {'workspace.jpg', 'scope.jpg', 'mark.svg', 'sea-small.webp', 'manrope.woff2', 'beiruti.woff2', 'OFL.txt'}
            bundled = path.parent == PLUGIN / 'assets' and path.name in assets
            if not bundled and path.name not in {'LICENSE','readme.txt'} and path.suffix not in {'.php', '.js', '.css'}:
                raise ValueError(f'Review plugin file before packaging {path.name}')
            entry = ZipInfo(path.relative_to(PLUGIN.parent).as_posix())
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, path.read_bytes(), ZIP_DEFLATED, compresslevel=9)
    digest = sha256(dest.read_bytes()).hexdigest()
    dest.with_suffix('.zip.sha256').write_text(f'{digest}  {dest.name}\n')
    return version, dest.relative_to(OUT).as_posix()


def build():
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    shutil.copytree(ROOT / 'assets', OUT / 'assets',
                    ignore=shutil.ignore_patterns('plates', '*.json'))
    version, download = package()
    for ar in [False, True]:
        site = Site(ar, version, download)
        for path, page in [(site.home, site.landing()), (site.docs, site.guide())]:
            (OUT / path).write_text(page, encoding='utf8')
    print(f'Built four pages and {download}')


if __name__ == '__main__':
    build()
