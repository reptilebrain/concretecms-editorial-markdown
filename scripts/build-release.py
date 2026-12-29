"""Build release bundles from the committed tree, never the working copy."""
import hashlib
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

HANDLE = 'editorial_markdown'
ROOT = Path(__file__).resolve().parents[1]
COMPOSER_VERSION = '2.11.4'
FILES = [f'{HANDLE}/{folder}/dashboard/system/automation/editorial_markdown.php'
         for folder in ('controllers/single_page', 'single_pages')] + [f'{HANDLE}/js/editorial-markdown.js', 'README.md', 'LICENSE', 'composer.json', 'SECURITY.md', 'CHANGELOG.md', 'runtime/composer.json', 'runtime/composer.lock',
         f'{HANDLE}/icon.png', 'docs/README.md', 'docs/images/cover.png', 'docs/images/dashboard.png', 'docs/images/export.png', 'docs/images/options.png',
         'examples/verify-catalog.php', 'examples/configure.php', 'examples/warm-index.php', f'{HANDLE}/controller.php', f'{HANDLE}/cli/verifyCatalog.php']


def git(*args):
    return subprocess.check_output(['git', *args], cwd=ROOT)


def bundle(tree, target):
    with zipfile.ZipFile(target, 'x') as archive:
        for path in sorted(tree.rglob('*')):
            if path.is_symlink() or path.name in {'.git', '.env', 'auth.json'}:
                raise ValueError(f'Unexpected path: {path}')
            if path.is_dir():
                continue
            rel = path.relative_to(tree).as_posix()
            vendor = f'{HANDLE}/runtime/vendor/' if rel.startswith(HANDLE + '/') else 'dependencies/vendor/'
            lib = vendor + 'league/html-to-markdown/'
            if rel.startswith(lib) and not (rel == lib + 'LICENSE' or rel.startswith(lib + 'src/')):
                continue
            if rel.startswith(vendor + 'bin/'):
                continue
            entry = zipfile.ZipInfo(rel)
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, path.read_bytes(), compress_type=zipfile.ZIP_DEFLATED)
    with zipfile.ZipFile(target) as archive:
        if archive.testzip() is not None:
            raise ValueError('Archive verification failed')
    return hashlib.sha256(target.read_bytes()).hexdigest() + '  ' + target.name + '\n'


def build(tree, output):
    version_info = subprocess.check_output(['composer', '--no-ansi', '--version'], text=True)
    if version_info.split()[:3] != ['Composer', 'version', COMPOSER_VERSION]:
        raise SystemExit(f'Release builds require Composer {COMPOSER_VERSION} on PATH.')
    commit = git('rev-parse', 'HEAD').decode().strip()
    docs = git('ls-tree', '-r', '--name-only', commit, '--', 'docs').decode().splitlines()
    paths = git('ls-tree', '-r', '--name-only', commit, '--', HANDLE).decode().splitlines()
    for name in set(FILES + paths + [d for d in docs if re.fullmatch(r'docs/[a-z-]+\.md', d)]):
        if name not in FILES and name not in docs and not re.fullmatch(rf'{HANDLE}/src/[A-Za-z0-9_]+\.php', name):
            raise ValueError(f'Review new package path before shipping: {name}')
        if not git('ls-tree', commit, '--', name).startswith(b'100644 blob '):
            raise ValueError(f'Expected a regular tracked file: {name}')
        dest = tree / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_bytes(git('show', f'{commit}:{name}'))
    controller = (tree / HANDLE / 'controller.php').read_text()
    version = re.search(r"\$pkgVersion\s*=\s*'(\d+\.\d+\.\d+)'", controller).group(1)
    if f"$pkgHandle = '{HANDLE}'" not in controller:
        raise ValueError('Package handle mismatch')
    print(f'Building {HANDLE} {version} from {commit}', flush=True)
    output.mkdir(parents=True, exist_ok=False)
    base = f'{HANDLE}-{version}'
    # Keep the installed layout independent of the source manifest directory.
    deps = tree / 'dependencies'
    (tree / 'runtime').rename(deps)
    checks = bundle(tree, output / f'{base}-dev.zip')
    subprocess.run(['composer', 'validate', '--no-check-publish', '--no-plugins'], cwd=deps, check=True)
    subprocess.run(['composer', 'install', '--no-dev', '--prefer-dist', '--no-interaction',
                    '--no-plugins', '--no-scripts', '--no-progress'], cwd=deps, check=True)
    for name in ['autoload.php', 'league/html-to-markdown/LICENSE', 'composer/LICENSE']:
        if not (deps / 'vendor' / name).is_file():
            raise ValueError(f'Missing runtime file: {name}')
    checks += bundle(tree, output / f'{base}.zip')
    with tempfile.TemporaryDirectory() as work:
        dashboard = Path(work)
        package = dashboard / HANDLE
        shutil.copytree(tree / HANDLE, package)
        shutil.copyfile(tree / 'LICENSE', package / 'LICENSE')
        shutil.copytree(deps / 'vendor', package / 'runtime/vendor')
        (package / 'runtime/vendor/composer/installed.json').unlink()
        checks += bundle(dashboard, output / f'{base}-dashboard.zip')
    (output / 'SHA256SUMS').write_text(checks)


if __name__ == '__main__':
    if len(sys.argv) != 2:
        sys.exit('Usage: python3 scripts/build-release.py NEW_OUTPUT_DIRECTORY')
    with tempfile.TemporaryDirectory() as work:
        build(Path(work), Path(sys.argv[1]).resolve())
