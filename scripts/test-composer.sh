#!/usr/bin/env bash
# Exercise Composer's path repository as a private consumer of the release tree.
set -euo pipefail
source_dir=$(realpath "${1:?Supply the extracted developer bundle}")
version=${2:?Supply the controller version}
consumer=$(mktemp -d)
trap 'rm -rf -- "$consumer"' EXIT
python3 - "$source_dir" "$version" "$consumer" <<'PY'
import json
import sys
from pathlib import Path

source, version, target = sys.argv[1:]
name = 'reptilebrain/concretecms-markdown-for-agents'
repo = {'type': 'path', 'url': source, 'options': {'symlink': False, 'versions': {name: version}}}
Path(target, 'composer.json').write_text(json.dumps({'repositories': [repo], 'require': {name: version}}))
PY
composer install --working-dir="$consumer" --prefer-dist --no-dev --no-interaction --no-plugins --no-scripts
composer audit --working-dir="$consumer" --locked --no-dev --no-interaction
installed="$consumer/vendor/reptilebrain/concretecms-markdown-for-agents"
diff -qr "$source_dir/editorial_markdown" "$installed/editorial_markdown"
MARKDOWN_BUNDLE="$installed" MARKDOWN_DEPENDENCIES="$consumer" bash tests/integration/run.sh
