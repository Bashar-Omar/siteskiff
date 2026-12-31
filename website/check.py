"""Validate built links, locale parity and the downloadable files without a server."""
from hashlib import sha256
from html.parser import HTMLParser
from urllib.parse import urlsplit
from zipfile import ZipFile

from build import OUT, PLUGIN


class Page(HTMLParser):
    def __init__(self, file):
        super().__init__()
        self.refs = []
        self.ids = set()
        self.feed(file.read_text(encoding='utf8'))

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if 'id' in attrs:
            assert attrs['id'] not in self.ids, attrs['id']
            self.ids.add(attrs['id'])
        for key in ('href', 'src'):
            if key in attrs:
                self.refs.append(urlsplit(attrs[key]))


pages = {path: Page(path) for path in OUT.glob('*.html')}
assert len(pages) == 4
for name, counterpart in [('index', 'ar'), ('docs', 'docs-ar')]:
    assert pages[OUT / (name + '.html')].ids == pages[OUT / (counterpart + '.html')].ids
for path, page in pages.items():
    for link in page.refs:
        if link.scheme:
            assert link.scheme == 'https' and link.hostname == 'github.com'
            continue
        target = (path.parent / link.path).resolve() if link.path else path
        assert target.is_relative_to(OUT) and target.is_file(), (path, target)
        if link.fragment:
            assert link.fragment in pages[target].ids, (target, link.fragment)

archive, = (OUT / 'downloads').glob('*.zip')
assert sha256(archive.read_bytes()).hexdigest() == archive.with_suffix('.zip.sha256').read_text().split()[0]
with ZipFile(archive) as z:
    files = {f.relative_to(PLUGIN.parent).as_posix(): f for f in PLUGIN.rglob('*') if f.is_file()}
    assert sorted(z.namelist()) == sorted(files)
    for name, f in files.items():
        assert z.read(name) == f.read_bytes(), name
assert not any(p.suffix in {'.php', '.py', '.json', '.env', '.sql'} for p in OUT.rglob('*'))
print('Website pages, anchors, languages, ZIP contents and checksum passed.')
