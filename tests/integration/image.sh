#!/usr/bin/env bash
# Run only inside a disposable compatibility image with a loopback-only database.
set -euo pipefail
suite=/suite
bundle=/bundle

test_dir=$(mktemp -d)
# The image web root is immutable. Use a disposable copy for real file collisions.
cp -R /app "$test_dir/site"
webroot="$test_dir/site/public"
export MARKDOWN_TEST_DIR="$test_dir" MARKDOWN_BUNDLE="$bundle"
export MARKDOWN_VERSION
MARKDOWN_VERSION=$(sed -nE "s/.*pkgVersion = '([0-9]+\.[0-9]+\.[0-9]+)';/\1/p" "$bundle/editorial_markdown/controller.php")
test -n "$MARKDOWN_VERSION"
php -r '
require "/app/vendor/autoload.php";
$v = Composer\InstalledVersions::getPrettyVersion("concrete5/core");
$ref = Composer\InstalledVersions::getReference("concrete5/core");
if ($v !== $argv[1] || $ref !== $argv[2]) {exit(1);}
printf("Composer %s %s PHP %s\n", $v, $ref, PHP_VERSION);
' "$1" "$2"
mkdir -p "$webroot/application/config/doctrine/proxies" "$webroot/application/config/generated_overrides" "$test_dir/exports"
cp -R /previous/editorial_markdown "$webroot/packages/"
# Read by the sourced lifecycle script.
# shellcheck disable=SC2034
db_port=127.0.0.1:3306
# shellcheck disable=SC2034
db_password=$MARIADB_PASSWORD
http_port=8901
origin="http://127.0.0.1:$http_port"
export EDITORIAL_MARKDOWN_WARM_ORIGIN="$origin"
trap 'if [[ -f "$test_dir/http.log" ]]; then tail -20 "$test_dir/http.log"; fi' ERR
source "$suite/lifecycle.sh"
# The legacy upgrade path above and this recent upgrade must both succeed.
source "$suite/tree.sh"
