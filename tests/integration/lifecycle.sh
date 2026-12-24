# Shared by the release ZIP runner and isolated compatibility images.
cd "$webroot"
concrete() { php concrete/bin/concrete --no-interaction --no-ansi "$@"; }
admin_password=$(openssl rand -hex 16)
concrete c5:install --db-server="$db_port" --db-username=markdown_ci --db-password="$db_password" \
  --db-database=markdown_ci --site='Markdown integration test' --canonical-url="$origin/" \
  --starting-point=atomik_blank --admin-email=admin@example.test --admin-password="$admin_password" \
  --site-locale=en_US --timezone=UTC --disable-marketplace-connect
fixture() { concrete c5:exec "$suite/fixture.php" "$@"; }
mv packages/editorial_markdown "$test_dir/previous-package"
if [[ -d /dashboard-bundle ]]; then source "$suite/dashboard.sh"; fi
cp -R "$bundle/editorial_markdown" packages/
concrete c5:package:install editorial_markdown
fixture clean-install
fixture request-cache
echo "PASS: clean install and llms.txt collision handling."
concrete c5:package:uninstall editorial_markdown
fixture uninstalled
mv packages/editorial_markdown "$test_dir/current-package"
mv "$test_dir/previous-package" packages/editorial_markdown
concrete c5:package:install editorial_markdown
fixture before-upgrade
mv packages/editorial_markdown "$test_dir/previous-package"
mv "$test_dir/current-package" packages/editorial_markdown
concrete c5:package:update editorial_markdown
fixture after-upgrade
echo "PASS: upgrade, saved selections and Dashboard navigation."
fixture seed
echo "<?php return ['prefix' => '/markdown', 'key' => '$(openssl rand -hex 32)'];" > application/config/editorial_markdown_discovery.php
if [[ ${MARKDOWN_BENCHMARK:-0} == 1 ]]; then
  for scenario in 2:0 27:0 27:25000 27:65537 171:0; do
    pages=${scenario%:*}
    rows=${scenario#*:}
    measure() { concrete c5:exec "$suite/benchmark.php" "$1" "$pages" "$rows"; }
    measure prepare
    concrete task:export-editorial-markdown
    measure cold
    for i in {1..5}; do
      measure revision
      if ((i % 2)); then measure live; measure warm; else measure warm; measure live; fi
    done
  done
  exit 0
fi
fixture queue-enable
fixture queue-event
concrete task:export-editorial-markdown --incremental
concrete c5:exec "$suite/recovery.php"
fixture queue-processed
echo "PASS: native signal, repeat migration and incremental worker."
concrete task:export-editorial-markdown
grep -Eq "^g-[a-f0-9]{24}$" "$test_dir/exports/active"
fixture queue
concrete task:export-editorial-markdown --dry-run
test -s "$test_dir/exports/rebuild.request"
concrete task:export-editorial-markdown
test ! -f "$test_dir/exports/rebuild.request"
grep -Fq '"exported":2' "$test_dir/exports/report.json"
generation=$(cat "$test_dir/exports/active")

if [[ -d /dashboard-bundle ]]; then check_scheduled_dashboard; fi
setsid env PHP_CLI_SERVER_WORKERS=2 php -S "127.0.0.1:$http_port" -t "$webroot" "$suite/router.php" > "$test_dir/http.log" 2>&1 &
server=$!
for ((i=0; i<40; i++)); do
  kill -0 "$server"
  if curl -fsS --max-time 1 "$origin/always-public.md" > /dev/null 2>&1; then break; fi
  sleep .25
done
kill -0 "$server"
fetch() { curl --noproxy '*' -sS --max-time 25 "$@"; }
fetch -f -D "$test_dir/public.headers" "$origin/always-public.md" > "$test_dir/public.md"
grep -Eiq '^Content-Type: *text/markdown' "$test_dir/public.headers"
grep -Fq 'Public content.' "$test_dir/public.md"
fetch -f "$origin/llms.txt" > "$test_dir/baseline"
grep -Fq "$origin/revocable.md" "$test_dir/baseline"

start_race() {
  local name=$1
  rm -f -- "$test_dir/"{arm,reading,resume,exports/index-snapshot.json}
  touch "$test_dir/arm"
  fetch -D "$test_dir/$name.headers" -o "$test_dir/$name.body" -w '%{http_code}' \
    "$origin/${2:-llms.txt}" > "$test_dir/$name.status" &
  request=$!
  for ((i=0; i<100; i++)); do
    if [[ -f "$test_dir/reading" ]]; then return; fi
    kill -0 "$request"
    sleep .05
  done
  printf 'The index did not reach the barrier for %s.\n' "$name" >&2
  return 1
}

finish_race() {
  local name=$1 status=$2
  touch "$test_dir/resume"
  wait "$request"
  [[ "$(cat "$test_dir/$name.status")" == "$status" ]]
  grep -Eiq '^Cache-Control:.*no-store' "$test_dir/$name.headers"
  [[ "$(cat "$test_dir/exports/active")" == "$generation" ]]
}

assert_filtered() {
  grep -Fq "$origin/always-public.md" "$1"
  if grep -Fq "$origin/revocable.md" "$1"; then
    printf 'The index still contains the revoked link.\n' >&2
    return 1
  fi
}

dashboard="$origin/dashboard/system/automation/editorial_markdown"
fetch "$dashboard" > "$test_dir/guest"
if grep -Fq 'Queue a full rebuild' "$test_dir/guest"; then exit 1; fi
fetch -f -D "$test_dir/html.headers" "$origin/revocable" > "$test_dir/html"
grep -Fq "<link rel=\"alternate\" type=\"text/markdown\" href=\"$origin/revocable.md\">" "$test_dir/html"
grep -Eiq '^Cache-Control:.*(no-store|no-cache)' "$test_dir/html.headers"
fetch -f "$origin/revocable?preview=1" > "$test_dir/query"
if grep -Fq 'text/markdown' "$test_dir/query"; then exit 1; fi
printf 'PASS: Dashboard registration, queue, dry-run, report and guest HTML discovery.\n'
concrete c5:exec "$suite/benchmark.php" capacity
concrete c5:exec "$suite/benchmark.php" prepare 2 65537
fixture deny
fetch -f "$origin/llms.txt" > "$test_dir/oversized.body"
assert_filtered "$test_dir/oversized.body"
fixture restore
fetch -f "$origin/llms.txt" | grep -Fq "$origin/revocable.md"
concrete c5:exec "$suite/benchmark.php" prepare 2 0
echo "PASS: snapshot capacity boundary, live revocation and restoration."
start_race cold
fixture deny
[[ "$(fetch -D "$test_dir/revoked.headers" -o "$test_dir/revoked.body" -w '%{http_code}' "$origin/revocable.md")" == 404 ]]
grep -Eiq '^Cache-Control:.*no-store' "$test_dir/revoked.headers"
[[ ! -s "$test_dir/revoked.body" ]]
finish_race cold 503
fetch "$origin/revocable" > "$test_dir/denied"
if grep -Fq 'text/markdown' "$test_dir/denied"; then exit 1; fi
grep -Eiq '^Retry-After: 5' "$test_dir/cold.headers"
[[ ! -s "$test_dir/cold.body" ]]
fetch -f -D "$test_dir/public.headers" "$origin/always-public.md" > "$test_dir/public.md"
grep -Eiq '^Content-Type: *text/markdown' "$test_dir/public.headers"
grep -Fq 'Public content.' "$test_dir/public.md"
fetch -f "$origin/llms.txt" > "$test_dir/retry.body"
assert_filtered "$test_dir/retry.body"
printf 'PASS: direct Markdown 404, index 503 with Retry-After, then filtered 200.\n'

fixture restore
fetch -f "$origin/revocable.md" | grep -F 'Revocable content.'
start_race warmed
fixture deny
concrete c5:exec "$bundle/examples/warm-index.php"
test -s "$test_dir/exports/index-snapshot.json"
finish_race warmed 200
assert_filtered "$test_dir/warmed.body"
printf 'PASS: an independently warmed snapshot returns filtered 200 in the original request.\n'

# The first worker run prebuilt the two page records with the pilot enabled.
fixture queue-enable
fixture delivery-on
fetch -f "$origin/llms.txt" > "$test_dir/worker-index"
assert_filtered "$test_dir/worker-index"
fetch -f "$origin/markdown/pages" > "$test_dir/catalog.json"
php -r '
$items = json_decode(file_get_contents($argv[1]), true, 16, JSON_THROW_ON_ERROR);
if (array_column($items["results"], "markdown") !== [$argv[2] . "/always-public.md"]) {exit(1);}
' "$test_dir/catalog.json" "$origin"
echo "PASS: bundled guest verifier excludes the revoked page."
fetch -f "$origin/always-public.md" > "$test_dir/worker.md"
cmp "$test_dir/public.md" "$test_dir/worker.md"
[[ "$(fetch -o "$test_dir/denied.md" -w '%{http_code}' "$origin/revocable.md")" == 404 ]]
test ! -s "$test_dir/denied.md"
fixture restore
fetch -f "$origin/revocable.md" | grep -F 'Revocable content.'
fetch -f "$origin/revocable" | grep -Fq 'type="text/markdown"'
start_race document revocable.md
fixture deny
finish_race document 404
test ! -s "$test_dir/document.body"
fixture restore
fetch -f "$origin/revocable.md" | grep -F 'Revocable content.'
echo "PASS: in-flight direct Markdown withheld on guest revocation."
fixture queue-update
for listing in llms.txt markdown/pages; do
  fetch -f "$origin/$listing" > "$test_dir/stale-list"
  grep -Fq 'Revocable' "$test_dir/stale-list"
  if grep -Fq 'always-public.md' "$test_dir/stale-list"; then exit 1; fi
done
[[ "$(fetch -o "$test_dir/stale.md" -w '%{http_code}' "$origin/always-public.md")" == 404 ]]
test ! -s "$test_dir/stale.md"
fetch -f "$origin/always-public" > "$test_dir/stale.html"
if grep -Fq 'type="text/markdown"' "$test_dir/stale.html"; then exit 1; fi
concrete task:export-editorial-markdown --incremental
fetch -f "$origin/always-public.md" | grep -F 'New public heading'
for listing in llms.txt markdown/pages; do
  fetch -f "$origin/$listing" > "$test_dir/current-list"
  grep -Fq 'New public heading' "$test_dir/current-list"
  grep -Fq 'always-public.md' "$test_dir/current-list"
done
test "$(cat "$test_dir/exports/active")" = "$generation"
echo "PASS: public worker delivery, guest revocation, stale discovery and republish without full rebuild."

# Replace existing attribute values without creating a new page version.
fixture choices-reset
for listing in llms-index.txt markdown/pages; do
  for change in choices-exclude choices-unlist; do
    fetch -f "$origin/$listing" > "$test_dir/choices-before"
    grep -Fq 'Revocable' "$test_dir/choices-before"
    start_race choices "$listing"
    fixture "$change"
    finish_race choices 200
    grep -Fq 'always-public.md' "$test_dir/choices.body"
    if grep -Eiq 'revocable' "$test_dir/choices.body"; then exit 1; fi
    fixture choices-reset
  done
done
start_race choices revocable.md
fixture choices-exclude
finish_race choices 404
test ! -s "$test_dir/choices.body"
fixture choices-reset
fetch -f "$origin/revocable.md" | grep -F 'Revocable content.'
echo "PASS: direct responses reflect changes to existing page attributes."

concrete c5:package:uninstall editorial_markdown
fixture uninstalled
concrete c5:package:install editorial_markdown
fixture reinstalled
test "$(fetch -o /dev/null -w '%{http_code}' "$origin/always-public.md")" = 404
test "$(fetch -o /dev/null -w '%{http_code}' "$origin/llms.txt")" = 404
test -s "$test_dir/exports/active"
concrete c5:package:uninstall editorial_markdown
fixture uninstalled
printf 'PASS: upgrade preserves settings, uninstall cleans them, and reinstall stays disabled.\n'
