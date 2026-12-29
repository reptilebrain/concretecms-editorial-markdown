#!/usr/bin/env bash
# Requires the integration image locally. Run once from a clean checkout.
set -euo pipefail
umask 077
here=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$here/../.." && pwd)
zip=$(realpath "${1:?Supply the v0.6.5 Dashboard ZIP}")
test "$(sha256sum <"$zip" | cut -d' ' -f1)" = 2f5399f331dd7eb4669e3328c8bd53883ebee990e261fa27cfb011818e54103a
work=$(mktemp -d)
echo "Results in $work"
cd "$work"
mkdir kit dash
cp "$here"/kit/* "$root/examples/verify-catalog.php" "$root/tests/integration/router.php" kit/
unzip -q "$zip" 'editorial_markdown/*' -d dash
chmod -R a+rX dash kit
export MARIADB_PASSWORD
MARIADB_PASSWORD=$(openssl rand -hex 20)
# Only remove containers created by this invocation, even if startup fails.
app=
db=
cleanup() {
    if [[ -n ${app:-} ]]; then docker rm -fv "$app" >/dev/null || true; fi
    if [[ -n ${db:-} ]]; then docker rm -fv "$db" >/dev/null || true; fi
}
trap cleanup EXIT
trap 'exit 1' INT TERM
db=$(docker run --pull never -d --network none --cpus .5 --memory 1g --tmpfs /var/lib/mysql:size=512m -e MARIADB_DATABASE=markdown_ci -e MARIADB_USER=markdown_ci -e MARIADB_PASSWORD -e MARIADB_RANDOM_ROOT_PASSWORD=1 mariadb:11.4.8)
for i in {1..45}; do
    if docker exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
    sleep 1
done
docker exec "$db" healthcheck.sh --connect --innodb_initialized
app=$(docker run -d --pull never --cpus .5 --memory 1g --network "container:$db" --cap-drop ALL --security-opt no-new-privileges -v "$PWD/kit:/suite:ro" -v "$PWD/dash:/dashboard-bundle:ro" -e MARIADB_PASSWORD --entrypoint sleep hh-platform-app:compat-9.5.8 6500)
docker exec "$app" bash /suite/setup
run() { docker exec "$app" bash /suite/go "$@"; }
main() {
    for n; do
        run seed "$n" setup 0 0
        for mode in direct scheduled cli fpm; do
            paths=(station-1.md markdown/pages llms-index.txt)
            if [[ $mode == direct ]]; then paths=(station-1 "${paths[@]}"); fi
            if [[ $mode == cli || $mode == fpm ]]; then paths+=('llms-index.txt?tree=@'); fi
            run "$mode" "$n" half 10 2 "${paths[@]}"
        done
    done
}
main 10 100 >series.log
cost() { docker exec -w /tmp/b/site/public "$app" php /suite/cost.php "$1" >>cost.csv; }
{
    cost half
    docker update --cpus 1 "$app"
    docker exec "$app" cat /sys/fs/cgroup/cpu.max
    cost one
    run direct 100 one 10 2 station-1 station-1.md
    run scheduled 100 one 10 2 station-1.md
    for mode in cli fpm; do run "$mode" 100 one 10 2 station-1.md 'llms-index.txt?tree=@'; done
    docker exec "$app" bash /suite/detail >detail.log 2>&1
    for n in {200..1000..100}; do run seed "$n" setup 0 0; done
    run direct 1000 one 4 1 station-1 station-1.md markdown/pages llms-index.txt
    run scheduled 1000 one 4 1 station-1.md markdown/pages llms-index.txt
    for mode in cli fpm; do run "$mode" 1000 one 4 1 station-1.md markdown/pages 'llms-index.txt?tree=@'; done
    for mode in cli fpm; do run "$mode" 1000 onereuse 2 0 llms-index.txt; done
} >more.log
docker exec "$app" bash /suite/control >control.log
python3 -B "$here/check.py" series.log more.log control.log
python3 "$here/summary.py" series.log more.log control.log >requests.csv
