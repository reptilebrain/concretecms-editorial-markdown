#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
lab=${CONCRETE_COMPATIBILITY:?Set CONCRETE_COMPATIBILITY to the isolated lab checkout}
bundle=$(realpath "${1:?Extracted operator bundle required}")
dashboard=$(realpath "${2:?Extracted Dashboard bundle required}")
work=$(mktemp -d)
db=
cleanup() {
  if [[ -n "$db" ]]; then docker rm -fv "$db" >/dev/null; fi
  rm -rf -- "$work"
}
trap cleanup EXIT
mkdir "$work/previous"
bash "$root/scripts/extract-upgrade.sh" 0.3.0 "$work/previous"
mkdir "$work/previous/recent"
bash "$root/scripts/extract-upgrade.sh" 0.6.4 "$work/previous/recent"
# Install only the pinned previous runtime in the disposable fixture.
composer install --working-dir="$work/previous/recent/dependencies" --no-dev --no-plugins --no-scripts --prefer-dist --no-interaction
diff -qr "$root/editorial_markdown" "$bundle/editorial_markdown"
for version in 9.5.5 9.5.6 9.5.7 9.5.8; do
  echo "Testing $version"
  read -r app revision database < <(PYTHONPATH="$lab/scripts" python3 -B - "$version" <<'PY'
import sys
from compatibility import candidate_images
_, candidate = candidate_images(sys.argv[1])
print(candidate['local_image_config_ids']['app'], candidate['core_revision'], candidate['base_images']['mariadb']['image'])
PY
  )
  export MARIADB_PASSWORD
  MARIADB_PASSWORD=$(openssl rand -hex 16)
  db=$(docker run --pull=never -d --network none --tmpfs /var/lib/mysql:rw,size=1g -e MARIADB_DATABASE=markdown_ci -e MARIADB_USER=markdown_ci \
    -e MARIADB_PASSWORD -e MARIADB_RANDOM_ROOT_PASSWORD=1 "$database")
  for ((i=0;i<60;i++)); do
    if docker exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
    sleep 1
  done
  docker exec "$db" healthcheck.sh --connect --innodb_initialized
  docker run --pull=never --rm --network "container:$db" --cap-drop ALL --security-opt no-new-privileges \
    --tmpfs /app/public/application/config:uid=21001,gid=21001 \
    --tmpfs /app/public/packages:uid=21001,gid=21001 \
    -v "$dashboard:/dashboard-bundle:ro" -v "$root/tests/integration:/suite:ro" -v "$bundle:/bundle:ro" -v "$work/previous:/previous:ro" \
    -e MARIADB_PASSWORD --entrypoint bash "$app" /suite/image.sh "$version" "$revision"
  docker rm -fv "$db" >/dev/null
  db=
  echo "PASS: Concrete $version ($revision)"
done
