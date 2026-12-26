# Exercise the Dashboard bundle with each host profile on the disposable site.
fixture dashboard-pretty
catalog="$origin/markdown/pages"
url="$origin/example.md"
config=application/config/editorial_markdown_discovery.php
socket="$test_dir/guest.sock"
# Match the documented on-demand pool. Test a cold request explicitly below.
cat > "$test_dir/guest.conf" <<EOF
[global]
error_log = /proc/self/fd/2
[guest]
listen = $socket
listen.mode = 0600
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 10s
env[EDITORIAL_MARKDOWN_ROOT] = $webroot
clear_env = no
request_terminate_timeout = 10s
EOF
cat > "$test_dir/router.php" <<'PHP'
<?php
if (str_starts_with($_SERVER['REQUEST_URI'], '/index.php')) {
    return false;
}
require '/suite/router.php';
PHP
save_mode() {
    local token
    token=$(token_for editorial_markdown/save)
    ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d enabled=1 \
        -d "delivery_mode=$1" -d "verifier=$2" -d index_path=/llms-index.txt -d "catalog=${3:-1}"
}
# A web host can block process creation while running a separate CLI scheduler.
php -d disable_functions=proc_open -S "127.0.0.1:$http_port" -t "$webroot" "$test_dir/router.php" > "$test_dir/http.log" 2>&1 &
ui_pid=$!
settings="$origin/dashboard/system/automation/editorial_markdown"
ui --retry 4 --retry-connrefused "$settings"
grep -Fq 'value="stored">' "$page"
grep -Fq 'value="incremental" disabled>' "$page"
grep -Fq 'cannot detect external jobs' "$page"
save_mode incremental cli
grep -q 'selected guest verifier did not respond' "$page"
save_mode stored cli
grep -Fq 'value="stored" selected>' "$page"
concrete task:export-editorial-markdown --rebuild
curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
kill "$ui_pid"
wait "$ui_pid" || true
for backend in cli fpm; do
    echo "Testing modes with $backend"
    echo "<?php return ['prefix'=>'/markdown','key'=>'$(openssl rand -hex 32)','verifier'=>'$backend','script'=>'/bundle/examples/verify-catalog.php','socket'=>'$socket'];" > "$config"
    if [[ $backend == fpm ]]; then
        sed -e 's/guest.sock/web.sock/' -e '/EDITORIAL_MARKDOWN_ROOT/d' "$test_dir/guest.conf" > "$test_dir/web.conf"
        php-fpm -F -y "$test_dir/web.conf" > "$test_dir/web.log" 2>&1 &
        web_pid=$!
        for i in {1..50}; do [[ -S $test_dir/web.sock ]] && break; sleep .1; done
        if [[ ! -S $test_dir/web.sock ]]; then tail -10 "$test_dir/web.log" >&2; exit 1; fi
    fi
    php -S "127.0.0.1:$http_port" -t "$webroot" "$test_dir/router.php" > "$test_dir/http.log" 2>&1 &
    ui_pid=$!
    settings="$origin/dashboard/system/automation/editorial_markdown"
    ui --retry 4 --retry-connrefused "$settings"
    grep -q 'name="delivery_mode"' "$page"
    grep -Fq 'PHP CLI — Verified' "$page"
    grep -Fq 'value="fpm" disabled>' "$page"
    save_mode direct "$backend" 0
    if [[ $backend == fpm ]]; then php /suite/web-fpm.php '/index.php?editorial_markdown=example.md'; fi
    curl -fsS "$url" | grep -q 'Dashboard sample.'
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$url?utm=example")" = 404
    test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$url")" = 404
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$catalog")" = 404
    save_mode direct "$backend"
    curl -fsS "$catalog" | grep -q 'Second'
    save_mode stored "$backend"
    grep -q 'On a schedule' "$page"
    concrete task:export-editorial-markdown --rebuild
    curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
    curl -fsS "$origin/llms-index.txt" | grep -q 'example.md'
    if [[ $backend == fpm ]]; then php /suite/web-fpm.php /example.md; fi
    save_mode incremental fpm
    grep -q 'selected guest verifier did not respond' "$page"
    curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
    if [[ $backend == fpm ]]; then
        php-fpm -F -y "$test_dir/guest.conf" > "$test_dir/guest.log" 2>&1 &
        guest=$!
        for i in {1..50}; do [[ -S $socket ]] && break; sleep .1; done
        test -S "$socket"
        ui "$settings"
        grep -Fq 'Dedicated PHP-FPM pool — Verified' "$page"
    fi
    save_mode incremental "$backend"
    if grep -Eq 'Export text index now|Queue a text index rebuild' "$page"; then exit 1; fi
    grep -q 'id="markdown-queue"' "$page"
    grep -Fq "href=\"$origin/llms-index.txt?tree=@\"" "$page"
    grep -Fq 'data-markdown-copy="markdown-tree-link"' "$page"
    if grep -Fq 'name="tree_discovery"' "$page"; then exit 1; fi
    test "$(cat llms.txt)" = 'Existing text'
    concrete task:export-editorial-markdown --incremental
    curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
    curl -fsS "$origin/markdown/pages" | grep -q 'Second'
    if [[ $backend == fpm ]]; then
        # The Dashboard edit and search tests have already modified /example.
        fixture catalog-seed
        concrete task:export-editorial-markdown --incremental
        curl -fsS "$origin/catalog-fixture.md" | grep -q 'Catalog probe sample.'
        for probe in paths blocks versions attributes placements; do
            test ! -e "$test_dir/catalog-$probe.ok"
            concrete c5:exec "$suite/catalog-$probe.php"
            test -f "$test_dir/catalog-$probe.ok"
            echo "Verified catalog probe $probe"
        done
        fixture catalog-clean
        concrete task:export-editorial-markdown --incremental
        test "$(curl -sS -o /dev/null -w '%{http_code}' "$origin/catalog-fixture.md")" = 404
    fi
    fixture dashboard-exclude
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$origin/example.md")" = 404
    fixture dashboard-restore
    concrete task:export-editorial-markdown --incremental
    curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
    # Exercise the default Dashboard JSON route without an operator prefix.
    sed -i "s|'prefix'=>'/markdown',||" "$config"
    source /suite/publishing.sh
    concrete task:export-editorial-markdown --incremental
    if [[ $backend == fpm ]]; then
        sleep 12
        php /suite/web-fpm.php /example.md
        kill -QUIT "$web_pid"
        wait "$web_pid"
        kill -QUIT "$guest"
        wait "$guest"
        test "$(curl -sS -o /dev/null -w '%{http_code}' "$origin/example.md")" = 404
        test "$(curl -sS -o "$test_dir/failed-list" -w '%{http_code}' "$catalog")" = 503
        test "$(cat "$test_dir/failed-list")" = '{}'
        ui "$settings"
        grep -Fq 'value="fpm" selected disabled>' "$page"
        grep -Fq 'private PHP-FPM check failed' "$page"
        grep -Fq 'Action required' "$page"
        save_mode incremental cli
        curl -fsS "$origin/example.md" | grep -q 'Dashboard sample.'
    fi
    kill "$ui_pid"
    wait "$ui_pid" || true
    echo "PASS: Dashboard delivery modes on $backend host."
done
rm "$config"
