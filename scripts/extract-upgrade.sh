#!/usr/bin/env bash
# Restore only a known, pinned upgrade fixture on a disposable installation.
set -euo pipefail
fixtures=$(cd "$(dirname "$0")/../tests/fixtures/upgrades" && pwd)
case "$1" in 0.2.0|0.2.1|0.3.0|0.5.2|0.6.0|0.6.1|0.6.2|0.6.3|0.6.4|0.6.5) ;; *) exit 1 ;; esac
target=$(realpath "${2:?Supply the empty package destination}")
test -d "$target"
test ! -e "$target/editorial_markdown"
cd "$fixtures"
sha256sum --check SHA256SUMS
paths=(editorial_markdown)
if [[ $1 == 0.6.4 || $1 == 0.6.5 ]]; then
    test ! -e "$target/dependencies"
    paths+=(dependencies/composer.json dependencies/composer.lock)
fi
tar -xzf "$1.tar.gz" --no-same-owner -C "$target" "${paths[@]}"
