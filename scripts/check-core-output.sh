#!/usr/bin/env bash
# Verify Composer revision, Core config and native byline template in each image.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
lab=${CONCRETE_COMPATIBILITY:?Set CONCRETE_COMPATIBILITY to the isolated lab checkout}
bundle=$(realpath "${1:?Extracted operator bundle required}")
for version in 9.5.5 9.5.6 9.5.7 9.5.8; do
  read -r app revision < <(PYTHONPATH="$lab/scripts" python3 -B - "$version" <<'PY'
import sys
from compatibility import candidate_images
_, candidate = candidate_images(sys.argv[1])
print(candidate['local_image_config_ids']['app'], candidate['core_revision'])
PY
  )
  docker run --pull=never --rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges \
    -v "$bundle/editorial_markdown:/check/editorial_markdown:ro" -v "$bundle/dependencies:/check/dependencies:ro" -v "$root/tests:/check/tests:ro" \
    --entrypoint php "$app" -r '
    $config = file_get_contents("/app/public/concrete/config/concrete.php");
    $expected = $argv[1] === "9.5.6" && $argv[2] === "68e0ace9665a94d3b321fcbdc7db6cb4f3943570"
        ? "9.5.5" : $argv[1];
    if (!preg_match("~^ *\\x27version\\x27 *=> *\\x27([^\\x27]+)\\x27~m", $config, $match) || $match[1] !== $expected) {
        throw new RuntimeException("Unexpected Core version");
    }
    printf("Core %s %s reports %s\n", $argv[1], $argv[2], $match[1]);
    ' "$version" "$revision"
  docker run --pull=never --rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges \
    -v "$bundle/editorial_markdown:/check/editorial_markdown:ro" -v "$bundle/dependencies:/check/dependencies:ro" -v "$root/tests:/check/tests:ro" \
    --entrypoint php "$app" /check/tests/editorial-output.php /app/vendor/autoload.php
done
