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
fixture tree-before
verify_prior_index
test -s "$test_dir/tree-state"
mv packages/editorial_markdown "$test_dir/tree-old"
mv "$test_dir/tree-current" packages/editorial_markdown
if [[ $MARKDOWN_VERSION == 0.5.2 ]]; then
    echo 'Same-version candidate. No package upgrade verified.'
else
    concrete c5:package:update editorial_markdown
fi
fixture tree-after
test -s "$test_dir/tree-state.ok"
verify_prior_index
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
    local leaf="$origin/optics/lens-51.md" out="$test_dir/tree-response" next
    fetch -f -D "$out.headers" "$discovery" > "$out"
    grep -iq '^Cache-Control: .*no-store' "$out.headers"
    grep -Fq "[Browse by section]($root)" "$out"
    grep -Fq "[Complete index]($origin/llms-index.txt)" "$out"
    fetch -fI "$discovery" > "$out.headers"
    grep -iq '^Content-Type: text/plain' "$out.headers"
    fetch -f "$root" > "$out"
    grep -Fq "[Explore](<$section>) — Compare lenses." "$out"
    fetch -f -D "$out.headers" "$section" > "$out"
    grep -Fq "](<$root>) > [Optics](<$section>)" "$out"
    test "$(grep -c '^- \[Lens ' "$out")" = 50
    if grep -Eq 'lens-51\.md|\[Explore\]' "$out"; then exit 1; fi
    next=$(sed -nE 's/^- \[Next pages\]\(<([^>]+)>\)$/\1/p' "$out")
    [[ $next == "$section&cursor="* ]]
    grep -Fq "<$next>; rel=\"next\"" "$out.headers"
    fetch -f "$next" > "$out"
    grep -Fq "[Lens 51](<$leaf>)" "$out"
    if grep -Eq '\[Next pages\]|\[Explore\]' "$out"; then exit 1; fi
    fetch -f "$leaf" | grep -Fq 'Lens manual 51.'
    test "$(fetch -o /dev/null -w '%{http_code}' "$root&cursor=${next##*&cursor=}")" = 400
    test "$(fetch -o /dev/null -w '%{http_code}' "$section&tree=@")" = 400
    test "$(fetch -H 'Authorization: Test' -o /dev/null -w '%{http_code}' "$section")" = 404

    # No worker or manual cache clear between permission changes and requests.
    fixture tree-deny-leaf
    fetch -f "$next" > "$out"
    if grep -Eiq 'lens-51|Lens 51' "$out"; then exit 1; fi
    test "$(fetch -o "$out" -w '%{http_code}' "$leaf")" = 404
    test ! -s "$out"
    fetch -f "$origin/optics/lens-1.md" | grep -Fq 'Lens manual 1.'
    fixture tree-restore-leaf
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"

    fixture tree-deny-parent
    fetch -f "$root" > "$out"
    if grep -Eiq 'optics|Compare lenses' "$out"; then exit 1; fi
    test "$(fetch -o "$out" -w '%{http_code}' "$next")" = 404
    test ! -s "$out"
    fixture tree-restore-parent
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"

    # Excluding an entire group must not hide the next public document.
    fixture tree-exclude-window
    fetch -f "$section" > "$out"
    if grep -Fq 'lens-' "$out"; then exit 1; fi
    next=$(sed -nE 's/^- \[Next pages\]\(<([^>]+)>\)$/\1/p' "$out")
    [[ $next == "$section&cursor="* ]]
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"
    fetch -f "$origin/llms-index.txt" > "$out"
    grep -Fq "$leaf" "$out"
    if grep -Fq 'lens-1.md' "$out"; then exit 1; fi
    fixture tree-deny-leaf
    fetch -f "$root" > "$out"
    grep -Fq "$origin/optics.md" "$out"
    if grep -Fq -e "[Explore](<$section>)" -e 'Compare lenses.' "$out"; then exit 1; fi
    fixture tree-restore-leaf
    fetch -f "$next" | grep -Fq "[Lens 51](<$leaf>)"
}
tree_test
concrete c5:package:uninstall editorial_markdown
fixture uninstalled
echo 'Verified section discovery, pagination, revocation and recovery.'
