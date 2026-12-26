# A clean site with a real administrator session and separate anonymous requests.
fixture dashboard-seed
cp -R /dashboard-bundle/editorial_markdown packages/
echo 'Existing text' > llms.txt
chmod 0555 "$(dirname "$webroot")"
test ! -w "$(dirname "$webroot")"
php -d disable_functions=exec,proc_open,popen,shell_exec,system,passthru -S "127.0.0.1:$http_port" -t "$webroot" > "$test_dir/http.log" 2>&1 &
ui_pid=$!
page="$test_dir/form.html"
jar="$test_dir/cookies"
ui() {
  curl --noproxy '*' -fsSL --max-time 40 -c "$jar" -b "$jar" -o "$page" "$@"
}
token_for() {
  php -r '
  $doc = new DOMDocument();
  @$doc->loadHTMLFile($argv[1]);
  foreach ($doc->getElementsByTagName("form") as $form) {
      if (!str_contains($form->getAttribute("action"), $argv[2])) continue;
      foreach ($form->getElementsByTagName("input") as $field) {
          if ($field->getAttribute("name") === "ccm_token") {
              echo $field->getAttribute("value");
              exit;
          }
      }
  }
  fwrite(STDERR, "Missing form: ".$argv[2].PHP_EOL);
  exit(1);
  ' "$page" "$1"
}
front="$origin/index.php"
ui --retry 4 --retry-connrefused "$front/login"
echo 'Testing Dashboard login'
token=$(token_for authenticate/concrete)
ui "$front/login/authenticate/concrete" -d uName=admin -d "uPassword=$admin_password" --data-urlencode "ccm_token=$token"
install=/dashboard/extend/install
ui "$front$install"
echo 'Testing native installation'
token=$(token_for install_package/editorial_markdown)
ui "$front$install/install_package/editorial_markdown" --data-urlencode "ccm_token=$token"
settings="$front/dashboard/system/automation/editorial_markdown"
ui "$settings"
echo 'Testing initial settings'
test -z "$(find "$(dirname "$webroot")" -maxdepth 1 -name 'editorial-markdown-*')"
check_sections() {
    grep -Fq 'data-server-info="Server information"' "$page"
    for heading in 'Overview' 'Publishing' 'Content updates' 'Your links' 'Advanced settings' 'Diagnostics' 'Installation checks'; do
        grep -Fq ">$heading<" "$page"
    done
    grep -Fq 'id="markdown-save"' "$page"
    grep -Fq "editorial-markdown.js" "$page"
}
check_sections
grep -Fq 'value="direct" selected>' "$page"
grep -Fq 'value="stored" disabled>' "$page"
grep -Fq 'value="incremental" disabled>' "$page"
grep -Fq 'Enable Pretty URLs' "$page"
grep -Fq 'Provide writable private storage' "$page"
grep -Fq 'Web PHP cannot start' "$page"
grep -Fq 'No private PHP-FPM pool configured' "$page"
token=$(token_for editorial_markdown/save)
ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d enabled=1 -d delivery_mode=stored -d index_path=/llms-index.txt
grep -Fq 'value="direct" selected>' "$page"
if grep -Eq 'name="index_snapshot"|value="rebuild"|value="export"|id="markdown-queue"' "$page"; then exit 1; fi
grep -q 'When requested' "$page"
token=$(token_for editorial_markdown/save)
test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$settings/save" -d operation=save -d enabled=1)" = 403
ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d enabled=1
grep -q 'Direct delivery settings saved' "$page"
echo 'Testing anonymous direct delivery'
fixture dashboard-retained
curl -fsS "$front" -o "$test_dir/home"
curl -fsS "$front?editorial_markdown=example.md" | grep -q 'Dashboard sample.'
url="$front/editorial-markdown?editorial_markdown=example.md"
curl -fsS -D "$test_dir/headers" "$url" -o "$test_dir/guest"
grep -Fi 'Content-Type: text/markdown' "$test_dir/headers"
grep -Fi 'no-store' "$test_dir/headers"
grep -F 'Dashboard sample.' "$test_dir/guest"
grep -F "$front/example" "$test_dir/guest"
curl -fsSI "$url" | grep -Fi 'Content-Type: text/markdown'
for invalid in "$url&x=1" "$url&editorial_markdown=index.md" "$front/editorial-markdown?editorial_markdown=../example.md" "$front/editorial-markdown?editorial_markdown=dashboard.md"; do
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$invalid")" = 404
done
test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$url")" = 404
test "$(curl -sS -X POST -o /dev/null -w '%{http_code}' "$url")" = 404
curl -fsS "$front/example" -o "$test_dir/original"
grep -qF 'Dashboard sample.' "$test_dir/original"
catalog="$front/editorial-markdown?editorial_markdown=pages"
grep -Fi "Link: <$catalog>; rel=\"index\"" "$test_dir/headers"
grep -Fq "href=\"$catalog\"" "$page"
grep -Fq "href=\"$front/editorial-markdown?editorial_markdown=index.md\"" "$page"
grep -Fq 'data-markdown-copy="markdown-index-link"' "$page"
curl -fsS "$origin/packages/editorial_markdown/js/editorial-markdown.js" | grep -F 'navigator.clipboard.writeText'
curl -fsS -D "$test_dir/json-headers" "$catalog" -o "$test_dir/catalog"
grep -Fi 'Content-Type: application/json' "$test_dir/json-headers"
grep -Fi 'no-store' "$test_dir/json-headers"
echo
grep -Fq 'Example' "$test_dir/catalog"
grep -Fq 'Second' "$test_dir/catalog"
if grep -Fq 'type="text/markdown"' "$test_dir/original"; then exit 1; fi
curl -fsSI "$catalog" | grep -Fi 'Content-Type: application/json'
test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$catalog")" = 404
test "$(curl -sS -H 'Authorization: Bearer test' -o /dev/null -w '%{http_code}' "$catalog")" = 404
test "$(curl -sS -X POST -o /dev/null -w '%{http_code}' "$catalog")" = 405
for invalid in limit=0 limit=26 limit=51 limit=01 'limit=1&limit=2' cursor=broken arbitrary=1; do
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$catalog&$invalid")" = 400
done
# Walk a one-item window and follow the catalogue's own next links.
next="$catalog&limit=1"
: > "$test_dir/links"
for ((i=0;i<10;i++)); do
    curl -fsS -D "$test_dir/window-header" "$next" -o "$test_dir/window"
    cursor=$(php -r '
        $data = json_decode(file_get_contents($argv[1]), true, 8, JSON_THROW_ON_ERROR);
        if (count($data["results"]) > 1) exit(1);
        foreach ($data["results"] as $item) {
            if (array_keys($item) !== ["title","url","markdown"]) exit(1);
            file_put_contents($argv[2], $item["markdown"].PHP_EOL, FILE_APPEND);
        }
        echo $data["next_cursor"] ?? "";
    ' "$test_dir/window" "$test_dir/links")
    if [[ -z $cursor ]]; then break; fi
    next="$catalog&limit=1&cursor=$cursor"
    grep -Fqi "Link: <$next>; rel=\"next\"" "$test_dir/window-header"
    test "$(curl -sS -o /dev/null -w '%{http_code}' "$catalog&limit=2&cursor=$cursor")" = 400
done
test -z "$cursor"
test "$(grep -Fxc "$url" "$test_dir/links")" = 1
test "$(grep -Fxc "$front/editorial-markdown?editorial_markdown=second.md" "$test_dir/links")" = 1
token=$(token_for editorial_markdown/save)
ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d enabled=1 -d alternate=1
curl -fsS "$front/example" -o "$test_dir/advertised"
grep -F "rel=\"alternate\" type=\"text/markdown\" href=\"$url\"" "$test_dir/advertised" | cut -c1-160
fixture cache-all
ui "$settings"
grep -Fq 'Full-page caching is on.' "$page"
fixture discovery-cache
curl -fsS "$front/example" -o "$test_dir/cold"
grep -Fq "type=\"text/markdown\" href=\"$url\"" "$test_dir/cold"
curl -fsS -D "$test_dir/hit.headers" "$front/example" -o "$test_dir/hit"
grep -Eiq '^Cache-Control:.*s-maxage=' "$test_dir/hit.headers"
if grep -Fq 'type="text/markdown"' "$test_dir/hit"; then exit 1; fi
fixture dashboard-deny
test "$(curl -sS -o "$test_dir/withheld" -w '%{http_code}' "$url")" = 404
test ! -s "$test_dir/withheld"
curl -sS "$front/example" -o "$test_dir/denied"
if grep -Fq 'type="text/markdown"' "$test_dir/denied"; then exit 1; fi
fixture dashboard-grant
fixture cache-blocks
curl -fsS "$front/example" -o "$test_dir/warm"
grep -Fq 'type="text/markdown"' "$test_dir/warm"
fixture dashboard-deny
curl -sS "$front/example" -o "$test_dir/denied"
if grep -Fq 'type="text/markdown"' "$test_dir/denied"; then exit 1; fi
test "$(curl -sS -o /dev/null -w '%{http_code}' "$url")" = 404
fixture dashboard-grant
curl -fsS "$front/example" -o "$test_dir/granted"
grep -Fq 'type="text/markdown"' "$test_dir/granted"
fixture cache-reset
echo 'PASS: Full-page cache, fresh discovery and immediate guest revocation.'
fixture dashboard-edit
curl -fsS "$front/example" -o "$test_dir/edited"
grep -Fq 'type="text/markdown"' "$test_dir/edited"
curl -fsS "$url" | grep -F 'Updated from Dashboard.'
fixture dashboard-exclude
test "$(curl -sS -o "$test_dir/withheld" -w '%{http_code}' "$url")" = 404
test ! -s "$test_dir/withheld"
curl -fsS "$catalog" -o "$test_dir/filtered"
if grep -Fq 'Example' "$test_dir/filtered"; then exit 1; fi
grep -Fq 'Second' "$test_dir/filtered"
fixture dashboard-restore
curl -fsS "$url" | grep -F 'Updated from Dashboard.'
curl -fsS "$catalog" -o "$test_dir/restored"
grep -Fq 'Example' "$test_dir/restored"
fixture dashboard-unlist
curl -fsS "$catalog" -o "$test_dir/unlisted"
curl -fsS "$front/example" -o "$test_dir/hidden"
if grep -Fq 'Example' "$test_dir/unlisted" || grep -Fq 'type="text/markdown"' "$test_dir/hidden"; then exit 1; fi
grep -Fq 'Second' "$test_dir/unlisted"
check_block_report() {
    local token
    ui "$settings"
    token=$(token_for editorial_markdown/review)
    ui "$settings/review" --data-urlencode "ccm_token=$token" -d boundary=0
    grep -Fq '<code>html</code>' "$page"
    grep -Fq '<small>/second</small>' "$page"
    grep -Fq 'data-review-status' "$page"
    grep -Fq 'data-progress' "$page"
    grep -Fq "$1" "$page"
    ui "$settings/review" --data-urlencode "ccm_token=$token" -d batch=1 -d boundary=0
    php -r '
        $group = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
        if ($group["count"] !== min(25, $group["total"]) || $group["errors"] !== 0
            || ($group["next"] !== null) !== ($group["total"] > 25)
            || !in_array("/second", array_column($group["items"], "path"), true)) {
            exit(1);
        }
    ' "$page"
}
test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$settings/review" -d boundary=0)" = 403
fixture dashboard-unsupported
check_block_report 'data-guest-check="/index.php/editorial-markdown?editorial_markdown=second.md"'
second="$front/editorial-markdown?editorial_markdown=second.md"
curl -fsS "$second" -o "$test_dir/partial"
grep -Fq 'Second sample.' "$test_dir/partial"
grep -Fxq -- '---' "$test_dir/partial"
grep -Fq '[Workshop](https://www.google.com/maps/search/?api=1&query=0%2C-12.5)' "$test_dir/partial"
grep -Fq 'Static HTML' "$test_dir/partial"
if grep -Eq 'Saved address|Unmapped HTML|Search widget' "$test_dir/partial"; then exit 1; fi
grep -Fq '> Some content is only available on the original page.' "$test_dir/partial"
for policy in strict tolerant; do
    ui "$settings"
    token=$(token_for editorial_markdown/save)
    ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d enabled=1 \
        -d publishing=1 -d pages=1 -d text_index=1 -d catalog=1 -d "unsupported_blocks=$policy"
    curl -fsS "$catalog" -o "$test_dir/catalog-policy"
    if [[ $policy == strict ]]; then
        check_block_report 'Withheld by strict mode'
        test "$(curl -sS -o /dev/null -w '%{http_code}' "$second")" = 404
        if grep -Fq 'second.md' "$test_dir/catalog-policy"; then exit 1; fi
    else
        curl -fsS "$second" -o "$test_dir/partial-again"
        cmp "$test_dir/partial" "$test_dir/partial-again"
        grep -Fq 'second.md' "$test_dir/catalog-policy"
    fi
done
echo 'PASS: Unsupported block policy and direct catalogue consistency.'
echo 'PASS: Direct catalogue, cursors, guest access, alternate links and search exclusion.'
echo 'PASS: Direct edit, exclusion and restoration without a worker.'
test "$(cat llms.txt)" = 'Existing text'
token=$(token_for editorial_markdown/save)
ui "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save
if curl -sS -D - -o /dev/null "$url" | grep -iq 'Content-Type: text/markdown'; then exit 1; fi
test -z "$(find "$(dirname "$webroot")" -maxdepth 1 -name 'editorial-markdown-*')"
chmod 0755 "$(dirname "$webroot")"
kill "$ui_pid"
wait "$ui_pid" || true
source "$suite/modes.sh"
mv llms.txt "$test_dir/original.txt"
concrete c5:package:uninstall editorial_markdown
fixture dashboard-clean
mv packages/editorial_markdown "$test_dir/dashboard-package"
echo 'PASS: Dashboard ZIP install, CSRF, activation, first guest export, collision and disable.'

check_scheduled_dashboard() {
    php -S "127.0.0.1:$http_port" -t "$webroot" > "$test_dir/dashboard.log" 2>&1 &
    local pid=$!
    jar="$test_dir/operator-cookies"
    ui --retry 4 --retry-connrefused "$front/login"
    token=$(token_for authenticate/concrete)
    ui "$front/login/authenticate/concrete" -d uName=admin -d "uPassword=$admin_password" --data-urlencode "ccm_token=$token"
    ui "$settings"
    check_sections
    grep -Fq 'On a schedule' "$page"
    grep -Fq 'Exported 2 of' "$page"
    grep -Fq 'form="markdown-save"' "$page"
    grep -Fq 'value="rebuild"' "$page"
    grep -Fq "href=\"$origin/llms.txt\"" "$page"
    grep -Fq "href=\"$origin/index.md\"" "$page"
    if grep -Fq 'id="markdown-index-link"' "$page"; then exit 1; fi
    kill "$pid"
    wait "$pid" || true
    echo 'PASS: Scheduled Dashboard, export report, index and advanced controls.'
}
