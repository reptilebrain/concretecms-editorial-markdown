#!/usr/bin/env bash
# Run from the repository root with a new output directory.
set -euo pipefail
out=$(realpath "${1:?Supply a new output directory}")
composer validate --strict --no-plugins
composer audit --locked --working-dir=runtime --no-interaction
python3 scripts/build-release.py "$out"
(cd "$out" && sha256sum -c SHA256SUMS)
python3 scripts/check-release-images.py "$out"/*-dev.zip "$out"/editorial_markdown-*[0-9].zip
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
unzip -q "$out"/editorial_markdown-*-dev.zip -d "$work/dev"
unzip -q "$out"/editorial_markdown-*[0-9].zip -d "$work/operator"
unzip -q "$out"/editorial_markdown-*-dashboard.zip -d "$work/dashboard"
for profile in dev operator; do
  test ! -e "$work/$profile/runtime"
  for manifest in composer.json composer.lock; do
    cmp "runtime/$manifest" "$work/$profile/dependencies/$manifest"
  done
  cmp docs/README.md "$work/$profile/docs/README.md"
done
test "$(ls -A "$work/dashboard")" = editorial_markdown
cmp "$work/operator/dependencies/vendor/autoload.php" "$work/dashboard/editorial_markdown/runtime/vendor/autoload.php"
diff -qr --exclude=runtime --exclude=LICENSE editorial_markdown "$work/dashboard/editorial_markdown"
for profile in dev operator dashboard; do
  icon="$work/$profile/editorial_markdown/icon.png"
  cmp editorial_markdown/icon.png "$icon"
  php -r '
    $image = imagecreatefrompng($argv[1]);
    if (!$image || imagesx($image) !== 194 || imagesy($image) !== 194) {
        exit(1);
    }
  ' "$icon"
done
test ! -e "$work/dev/dependencies/vendor"
diff -qr --exclude=vendor "$work/dev" "$work/operator"
diff -qr editorial_markdown "$work/operator/editorial_markdown"
# shellcheck disable=SC2016 # PHP reads its own argument vector.
php -r 'require $argv[1]; exit(class_exists(League\HTMLToMarkdown\HtmlConverter::class) ? 0 : 1);' \
  "$work/operator/dependencies/vendor/autoload.php"
file=$(basename "$out"/editorial_markdown-*[0-9].zip)
version=${file#editorial_markdown-}
export MARKDOWN_VERSION=${version%.zip}
test -f "$out/editorial_markdown-$MARKDOWN_VERSION-dev.zip"
test -f "$out/editorial_markdown-$MARKDOWN_VERSION-dashboard.zip"
MARKDOWN_BUNDLE="$work/operator" bash tests/integration/run.sh
bash scripts/test-composer.sh "$work/dev" "$MARKDOWN_VERSION"
