#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
suite="$root/tests/integration"
bundle=${MARKDOWN_BUNDLE:-$root}
export MARKDOWN_BUNDLE="$bundle"
version_from_file=$(sed -nE "s/.*pkgVersion = '([0-9]+\.[0-9]+\.[0-9]+)';/\1/p" "$bundle/editorial_markdown/controller.php")
test -n "$version_from_file"
test "${MARKDOWN_VERSION:-$version_from_file}" = "$version_from_file"
export MARKDOWN_VERSION="$version_from_file"
test_dir=$(mktemp -d)
export MARKDOWN_TEST_DIR="$test_dir"
db=
server=

cleanup() {
  local result=$?
  if [[ -n "$server" ]]; then kill -- "-$server" 2>/dev/null || true; fi
  if [[ -n "$db" ]]; then docker rm -fv "$db" >/dev/null || true; fi
  if ((result != 0)) && [[ -f "$test_dir/http.log" ]]; then
    tail -80 "$test_dir/http.log" >&2
    for file in "$test_dir/"*.headers; do
      if [[ -f "$file" ]]; then sed -n '1p; /^Retry-After:/Ip' "$file" >&2; fi
    done
  fi
  rm -rf -- "$test_dir"
}
trap cleanup EXIT

version=9.5.7
archive=${CONCRETE_TEST_ZIP:-"$test_dir/concrete.zip"}
if [[ -z "${CONCRETE_TEST_ZIP:-}" ]]; then
  curl -fsSL --retry 3 --max-time 180 \
    "https://github.com/concretecms/concretecms/releases/download/$version/concrete-cms-$version.zip" -o "$archive"
fi
printf 'ac35ffa4c652f706800bb27d9affcc5e5441675343ef9eb5cdacd8f308c2bec0  %s\n' "$archive" | sha256sum --check
unzip -q "$archive" -d "$test_dir"
webroot="$test_dir/concrete-cms-$version"
mkdir -p "$webroot/packages" "$test_dir/exports"
# Cover both supported upgrade origins in the two distribution jobs.
previous=0.2.0
if [[ -n ${MARKDOWN_DEPENDENCIES:-} ]]; then
  previous=0.2.1
elif [[ "$bundle" == "$root" ]]; then
  export MARKDOWN_DEPENDENCIES="$root/runtime"
fi
bash "$root/scripts/extract-upgrade.sh" "$previous" "$webroot/packages"

db_password=$(openssl rand -hex 16)
db=$(docker run --detach --publish 127.0.0.1::3306 \
  -e MARIADB_DATABASE=markdown_ci -e MARIADB_USER=markdown_ci \
  -e MARIADB_PASSWORD="$db_password" -e MARIADB_RANDOM_ROOT_PASSWORD=1 \
  mariadb@sha256:33a6653ab666774f48818120045f9367a81cd4c54c027412fe294a7d1274e2dc)
db_port=$(docker port "$db" 3306/tcp)
for ((i=0; i<60; i++)); do
  if docker exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
  sleep 1
done
docker exec "$db" healthcheck.sh --connect --innodb_initialized

http_port=$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1", 0)); print(s.getsockname()[1])')
origin="http://127.0.0.1:$http_port"
export EDITORIAL_MARKDOWN_WARM_ORIGIN="$origin"
source "$suite/lifecycle.sh"
