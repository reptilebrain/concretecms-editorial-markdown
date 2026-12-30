# The disposable matrix site has finished its legacy upgrade and uninstall tests.
# Keep the server running so each guest request uses the real front controller.
: "${test_dir:?}" "${origin:?}"
test "$PWD" = "$MARKDOWN_TEST_DIR/site/public"
test ! -e llms.txt
mkdir -m 700 "$test_dir/tree-store"
echo 'Existing publisher' > llms.txt
mv packages/editorial_markdown "$test_dir/tree-current"
cp -R /previous/recent/editorial_markdown packages/
concrete c5:package:install editorial_markdown
verify_prior_index() {
    for _ in {1..10}; do
        concrete task:export-editorial-markdown --incremental
        if [[ $(fetch -o "$test_dir/optics" -w '%{http_code}' "$origin/optics.md") == 200 ]]; then
            grep -Fq 'Optics catalogue.' "$test_dir/optics"
            fetch -f "$origin/prior-index.txt" > "$test_dir/previous-index"
            grep -Fq "$origin/optics.md" "$test_dir/previous-index"
            return 0
        fi
    done
    return 1
}
# Use the same private path through the upgrade, replacing the whole runtime.
install_tree_runtime() {
    local deps="$test_dir/tree-dependencies"
    cp -R "$1" "$deps"
    php -r 'require $argv[1]; exit(Composer\InstalledVersions::getPrettyVersion("league/html-to-markdown") === $argv[2] ? 0 : 1);' \
        "$deps/vendor/autoload.php" "$2"
}
install_tree_runtime /previous/recent/dependencies 5.2.10
fixture tree-before
concrete task:export-editorial-markdown
test -s "$test_dir/tree-store/active"
verify_prior_index
grep -Fq 'Static optics guide.' "$test_dir/optics"
fetch -f "$origin/phone.md" > "$test_dir/phone"
grep -Fq 'Telephone service.' "$test_dir/phone"
grep -Fq '[Call](tel:+468123)' "$test_dir/phone"
fetch -f "$origin/code-sample.md" > "$test_dir/old-code"
grep -Fq 'Path \\`<sample>`' "$test_dir/old-code"
grep -Fq "$origin/code-sample.md" "$test_dir/previous-index"
inline_fixture() {
    concrete c5:exec "$suite/inline.php" "$1" | tee "$test_dir/inline.log"
    grep -Fxq "Verified inline fixture $1" "$test_dir/inline.log"
}
inline_fixture prepare
inline_fixture old
echo 'Verified 0.6.5 inline links with approved files.'
fixture tree-record
test -s "$test_dir/tree-state.prior"
cp "$test_dir/optics" "$test_dir/old-optics"
test -s "$test_dir/tree-state"
mv packages/editorial_markdown "$test_dir/tree-old"
# Stage the new release at upgrade time. Moving the original fixture back can
# preserve the same whole-second mtime as 0.6.5 and leave its bytecode in OPcache.
cp -R "$test_dir/tree-current" packages/editorial_markdown
test "$(stat -c %Y packages/editorial_markdown/src/ExportReader.php)" -gt \
    "$(stat -c %Y "$test_dir/tree-old/src/ExportReader.php")"
test "$MARKDOWN_VERSION" != 0.6.5
mv "$test_dir/tree-dependencies" "$test_dir/old-dependencies"
install_tree_runtime "$bundle/dependencies" 5.2.11
concrete c5:package:update editorial_markdown
fixture tree-after
test -s "$test_dir/tree-state.ok"
# The first requests must work before either job runs. Never serve a withdrawn document.
check_upgrade() {
    local output="$test_dir/upgrade-response"
    fetch -f "$origin/optics.md" > "$output"
    cmp "$test_dir/old-optics" "$output"
    fetch -f "$origin/prior-index.txt" > "$output"
    grep -Fq "$origin/optics.md" "$output"
    if grep -Fq "$origin/code-sample.md" "$output"; then exit 1; fi
    test "$(fetch -D "$output.headers" -o "$output" -w '%{http_code}' "$origin/code-sample.md")" = 404
    test ! -s "$output"
    grep -Eiq '^Cache-Control:.*no-store' "$output.headers"
    fetch -f "$origin/phone.md" > "$output"
    cmp "$test_dir/phone" "$output"
    fixture tree-deny-parent
    test "$(fetch -o "$output" -w '%{http_code}' "$origin/optics.md")" = 404
    test ! -s "$output"
    fetch -f "$origin/prior-index.txt" > "$output"
    if grep -Fqi 'optics' "$output"; then exit 1; fi
    grep -Fq "$origin/tripods.md" "$output"
    fixture tree-restore-parent
    fetch -f "$origin/optics.md" > "$output"
    cmp "$test_dir/old-optics" "$output"
}
check_upgrade
fixture tree-scheduled
check_upgrade
fixture tree-incremental
echo 'Verified previous exports and live revocation before worker restart.'
for _ in {1..20}; do
    concrete task:export-editorial-markdown --incremental
    fixture tree-refreshed
    if [[ -f $test_dir/tree-state.refreshed ]]; then break; fi
done
test -f "$test_dir/tree-state.refreshed"
verify_prior_index
for _ in {1..10}; do
    if [[ $(fetch -o "$test_dir/phone" -w '%{http_code}' "$origin/phone.md") == 200 ]]; then break; fi
    concrete task:export-editorial-markdown --incremental
done
fetch -f "$origin/phone.md" | grep -Fq '[Call](tel:+468123)'
fetch -f -D "$test_dir/code.headers" "$origin/code-sample.md" > "$test_dir/new-code"
grep -Eiq '^Cache-Control:.*no-store' "$test_dir/code.headers"
grep -Fq 'Path \\<code>&#60;sample&#62;</code>' "$test_dir/new-code"
grep -Fq "$origin/code-sample.md" "$test_dir/previous-index"
echo 'Verified converter 5.2.10 to 5.2.11, changed code withheld and regenerated.'
echo 'Verified unchanged phone link across upgrade.'
echo 'Verified updated fingerprint and unchanged Markdown after reconciliation.'
test "$(cat llms.txt)" = 'Existing publisher'
mv llms.txt "$test_dir/tree-existing"
discovery="$origin/llms.txt"
test "$(fetch -o /dev/null -w '%{http_code}' "$discovery")" = 404
fixture tree-seed
for _ in {1..20}; do
    concrete task:export-editorial-markdown --incremental
    fixture tree-ready
    if [[ -f $test_dir/tree-state.ready ]]; then break; fi
done
test -f "$test_dir/tree-state.ready"

tree_test() {
    local root="$origin/llms-index.txt?tree=@" section="$origin/llms-index.txt?tree=optics"
    local encoded="$origin/llms-index.txt?tree=%40" invalid url
    local leaf="$origin/optics/lens-51.md" out="$test_dir/tree-response" next
    fetch -f -D "$out.headers" "$discovery" > "$out"
    grep -iq '^Cache-Control: .*no-store' "$out.headers"
    grep -Fq "[Browse by section]($root)" "$out"
    grep -Fq "[Complete index]($origin/llms-index.txt)" "$out"
    fetch -fI "$discovery" > "$out.headers"
    grep -iq '^Content-Type: text/plain' "$out.headers"
    fetch -f "$root" > "$out"
    grep -Fq "[Complete index](<$origin/llms-index.txt>)" "$out"
    grep -Fq "[Explore](<$section>) — Compare lenses." "$out"
    fetch -f -D "$out.headers" "$encoded" > "$out.encoded"
    grep -iq '^Cache-Control: .*no-store' "$out.headers"
    cmp "$out" "$out.encoded"
    for url in "$root" "$encoded"; do
        test "$(fetch -I -D "$out.headers" -o /dev/null -w '%{http_code}' "$url")" = 200
        grep -iq '^Cache-Control: .*no-store' "$out.headers"
    done
    for invalid in '' '%2540' '%4' '%40&tree=@' '%40&extra=1' '%40&cursor=broken'; do
        test "$(fetch -o /dev/null -w '%{http_code}' "$origin/llms-index.txt?tree=$invalid")" = 400
    done
    test "$(fetch -H 'Authorization: Test' -o /dev/null -w '%{http_code}' "$encoded")" = 404
    echo 'Verified literal and encoded tree roots, HEAD and invalid queries.'
    fetch -f -D "$out.headers" "$section" > "$out"
    if grep -Fq "(<$origin/llms-index.txt>)" "$out"; then exit 1; fi
    grep -Fq "](<$root>) > [Optics](<$section>)" "$out"
    test "$(grep -c '^- \[Lens ' "$out")" = 50
    if grep -Eq 'lens-51\.md|\[Explore\]' "$out"; then exit 1; fi
    next=$(sed -nE 's/^- \[Next pages\]\(<([^>]+)>\)$/\1/p' "$out")
    [[ $next == "$section&cursor="* ]]
    grep -Fq "<$next>; rel=\"next\"" "$out.headers"
    fetch -f "$next" > "$out"
    if grep -Fq "(<$origin/llms-index.txt>)" "$out"; then exit 1; fi
    grep -Fq "[Lens 51](<$leaf>)" "$out"
    if grep -Eq '\[Next pages\]|\[Explore\]' "$out"; then exit 1; fi
    fetch -f "$leaf" > "$out"
    grep -Fq 'Lens manual 51.' "$out"
    grep -Fq '| Småland |' "$out"
    grep -Fq '[Desk](tel:+468123)' "$out"
    if grep -Fq 'internal note' "$out"; then exit 1; fi
    echo 'Verified static table, entity, comment and phone link.'
    test "$(fetch -o /dev/null -w '%{http_code}' "$root&cursor=${next##*&cursor=}")" = 400
    test "$(fetch -o /dev/null -w '%{http_code}' "$encoded&cursor=${next##*&cursor=}")" = 400
    test "$(fetch -o /dev/null -w '%{http_code}' "$section&tree=@")" = 400
    test "$(fetch -H 'Authorization: Test' -o /dev/null -w '%{http_code}' "$section")" = 404

    # No worker or manual cache clear between permission changes and requests.
    fixture tree-deny-leaf
    fetch -f "$next" > "$out"
    if grep -Fq "(<$origin/llms-index.txt>)" "$out"; then exit 1; fi
    if grep -Eiq 'lens-51|Lens 51' "$out"; then exit 1; fi
    test "$(fetch -o "$out" -w '%{http_code}' "$leaf")" = 404
    test ! -s "$out"
    fetch -f "$origin/optics/lens-1.md" | grep -Fq 'Lens manual 1.'
    fixture tree-restore-leaf
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"

    fixture tree-deny-parent
    fetch -f "$root" > "$out"
    fetch -f "$encoded" > "$out.encoded"
    cmp "$out" "$out.encoded"
    if grep -Eiq 'optics|Compare lenses' "$out"; then exit 1; fi
    test "$(fetch -o "$out" -w '%{http_code}' "$next")" = 404
    test ! -s "$out"
    fixture tree-restore-parent
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"

    # Excluding an entire group must not hide the next public document.
    fixture tree-exclude-window
    fetch -f "$root" > "$out"
    grep -Fq "[Complete index](<$origin/llms-index.txt>)" "$out"
    if grep -Fq "[Explore](<$section>)" "$out"; then exit 1; fi
    cp "$out" "$out.sparse"
    fetch -f "$section" > "$out"
    if grep -Fq "(<$origin/llms-index.txt>)" "$out"; then exit 1; fi
    if grep -Fq 'lens-' "$out"; then exit 1; fi
    next=$(sed -nE 's/^- \[Next pages\]\(<([^>]+)>\)$/\1/p' "$out")
    [[ $next == "$section&cursor="* ]]
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"
    fetch -f "$origin/llms-index.txt" > "$out"
    grep -Fq "$leaf" "$out"
    if grep -Fq 'lens-1.md' "$out"; then exit 1; fi
    fixture tree-deny-leaf
    fetch -f "$root" > "$out"
    cmp "$out.sparse" "$out"
    grep -Fq "$origin/optics.md" "$out"
    if grep -Fq -e "[Explore](<$section>)" -e 'Compare lenses.' "$out"; then exit 1; fi
    fixture tree-restore-leaf
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"
}
tree_test
source "$suite/inline.sh"
concrete c5:package:uninstall editorial_markdown
fixture uninstalled
echo 'Verified section discovery, pagination, revocation and recovery.'
