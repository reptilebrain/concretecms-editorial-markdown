#!/usr/bin/env bash
# Keep the server private. CI checks the reviewed result against release inputs.
set -Eeuo pipefail
cd "$(dirname "$0")/.."
receipt=tests/compatibility.txt
inputs=(editorial_markdown dependencies composer.json examples scripts tests/integration tests/editorial-output.php tests/fixtures)
digest() { git ls-tree -r HEAD -- "${inputs[@]}" | sha256sum | cut -d' ' -f1; }
fingerprint=$(digest)
verify() {
  # The two runners emit ordered blocks. Never pool successes across profiles.
  local version rev reported line result
  local -a versions=(9.5.5 9.5.6 9.5.7 9.5.8)
  local -A revisions=()
  {
    read -r line && [[ "$line" == "Inputs $fingerprint" ]] || return 1
    read -r line && [[ "$line" =~ ^Tested\ [0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || return 1
    for version in "${versions[@]}"; do
      read -r line || return 1
      [[ "$line" =~ ^Core\ ([^[:space:]]+)\ ([0-9a-f]{40})\ reports\ ([^[:space:]]+)$ ]] || return 1
      rev=${BASH_REMATCH[2]}
      reported=$version
      if [[ $version == 9.5.6 && $rev == 68e0ace9665a94d3b321fcbdc7db6cb4f3943570 ]]; then reported=9.5.5; fi
      [[ "$line" == "Core $version $rev reports $reported" ]] || return 1
      revisions[$version]=$rev
      read -r line && [[ "$line" == 'Editorial output regressions passed.' ]] || return 1
    done
    for version in "${versions[@]}"; do
      rev=${revisions[$version]}
      read -r line && [[ "$line" == "Composer $version $rev PHP "* ]] || return 1
      [[ "${line##* }" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || return 1
      for result in 'Full-page cache, fresh discovery and immediate guest revocation.' 'Unsupported block policy and direct catalogue consistency.' 'Direct catalogue, cursors, guest access, alternate links and search exclusion.' 'Direct edit, exclusion and restoration without a worker.' 'Dashboard delivery modes on cli' 'Dashboard delivery modes on fpm' 'Dashboard ZIP' 'clean install' 'upgrade, saved selections' 'corrupt object repaired' 'native signal' 'Scheduled Dashboard' 'Dashboard registration' 'snapshot capacity boundary, live revocation and restoration.' 'direct Markdown' 'an independently warmed' 'bundled guest verifier' 'in-flight direct Markdown' 'public worker delivery' 'direct responses reflect changes to existing page attributes.' 'unrelated table protected' 'upgrade preserves'; do
        read -r line && [[ "$line" == "PASS: $result"* ]] || return 1
      done
      read -r line && [[ "$line" == "PASS: Concrete $version ($rev)" ]] || return 1
    done
    if read -r line || [[ -n $line ]]; then return 1; fi
  } < "$1"
}
if [[ ${1:-} == --check ]]; then
  trap 'echo "Missing or stale compatibility results. Run scripts/release-matrix.sh on the lab host." >&2' ERR
  verify "$receipt"
  echo "Compatibility evidence matches the release inputs."
  exit 0
fi
if [[ -n $(git status --porcelain -- "${inputs[@]}") ]]; then
  echo "Commit test and release inputs before running the matrix." >&2
  exit 1
fi
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
python3 scripts/build-release.py "$work/dist"
(cd "$work/dist" && sha256sum -c SHA256SUMS)
python3 scripts/check-release-images.py "$work/dist"/*-dev.zip "$work/dist"/editorial_markdown-*[0-9].zip
unzip -q "$work"/dist/editorial_markdown-*[0-9].zip -d "$work/bundle"
unzip -q "$work"/dist/*-dashboard.zip -d "$work/dashboard"
bash scripts/check-core-output.sh "$work/bundle" | tee "$work/output"
bash scripts/test-compatibility.sh "$work/bundle" "$work/dashboard" | tee "$work/lifecycle"
[[ $(digest) == "$fingerprint" && -z $(git status --porcelain -- "${inputs[@]}") ]]
{
  echo "Inputs $fingerprint"
  echo "Tested $(date -u +%F)"
  grep -E '^(Core |Editorial output regressions passed\.)' "$work/output"
  grep -E '^(Composer |PASS: )' "$work/lifecycle"
} > "$work/result"
verify "$work/result"
# A missing result in one profile cannot be supplied by a duplicate in another.
awk '/^PASS: clean install/ { n++; if (n == 1) next; if (n == 2) print } { print }' \
  "$work/result" > "$work/unbalanced"
if verify "$work/unbalanced"; then
  echo "Incorrectly accepted an incomplete profile." >&2
  exit 1
fi
cp "$work/result" "$receipt"
