"""Check local inline Markdown images in the packaged README and guides."""
import posixpath
import re
import sys
from pathlib import PurePosixPath
from urllib.parse import unquote, urlsplit
from zipfile import ZipFile

image = re.compile(r'!\[[^\]\n]*\]\(\s*(<[^>]+>|[^\s)]+)')
missing = []
for filename in sys.argv[1:]:
    with ZipFile(filename) as archive:
        files = set(archive.namelist())
        guides = sorted(name for name in files if name.startswith('docs/') and name.endswith('.md'))
        for name in ['README.md', *guides]:
            for target in image.findall(archive.read(name).decode('utf-8')):
                url = urlsplit(target.strip('<>'))
                if url.scheme or url.netloc:
                    continue
                path = posixpath.normpath(PurePosixPath(name).parent / unquote(url.path))
                if path not in files:
                    missing.append(f'{PurePosixPath(filename).name}: {name} references missing image {target}')

if missing:
    sys.exit('\n'.join(missing))
