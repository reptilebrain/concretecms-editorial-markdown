# Development

## Repository map

| Location | Purpose |
| --- | --- |
| `editorial_markdown/` | Installable package, Dashboard and delivery code |
| `runtime/` | Locked Composer files for the release builder. The operator and developer ZIPs ship them under `dependencies/`. |
| `examples/` | Operator configuration, verifier and index warmer |
| `scripts/` | Release packaging and compatibility runners |
| `tests/integration/` | Disposable Concrete installations and lifecycle tests |
| `tests/fixtures/upgrades/` | Package-only snapshots for migration tests |
| `tests/compatibility.txt` | Generated compatibility evidence tied to the release inputs |

Run commands from a full Git checkout. Distribution ZIPs omit test harnesses and Git history. Keep local release builds in `dist/` or outside the checkout.

## Choosing which Concrete versions to test

Start with the newest supported Concrete CMS version (currently 9.5.8). Run the relevant functional, permission and regression tests on that version during development, including prototypes and performance optimizations. Keep the same version and fixture when comparing benchmark results.

- If you suspect a version-specific issue, reproduce it on the affected versions and verify the fix there.
- If a change relies on Concrete internals that may differ between versions, consider checking the oldest supported version early.
- Run lab jobs sequentially until parallel execution has been validated.

The 0.6.5 matrix installs the old operator dependencies from the 0.6.4 fixture only inside the isolated test environment. An offline run needs cached distribution archives for both 5.2.8 and 5.2.10. For the current source checkout, cache 5.2.10 for the isolated 0.6.5 fixture and 5.2.11 for the candidate. The old dependency is for upgrade testing only.

Before creating a release draft, run the [full compatibility matrix](#required-compatibility-matrix) against the committed release inputs. Only the full run can update `tests/compatibility.txt`. Existing pull request checks still apply.

## PHP checks

Pull requests run a separate PER-CS check with PHP CS Fixer 3.95.33 on PHP 8.4. To reproduce it locally with the same standalone tool, run the following from the repository root.

```sh
for dir in editorial_markdown examples tests; do
  php-cs-fixer fix --dry-run --diff --using-cache=no --rules=@PER-CS "$dir" || exit 1
done
```

### Output regression tests

Install the locked dependencies with `composer install --working-dir=runtime --no-plugins --no-scripts`, then run `php tests/editorial-output.php`. The regression tests use fixtures for Concrete and load the URI library from the development dependencies. To use an installed Concrete project's autoloader and native byline template, pass `/path/to/Concrete/vendor/autoload.php` as the optional first argument.

Run `bash tests/integration/run.sh` after installing the locked converter to test upgrades from v0.2.0, concurrent guest access revocation, uninstallation and clean reinstallation. The release suite also tests an upgrade from 0.2.1 in the Composer consumer. The upgrade tests use checksummed package snapshots from tests/fixtures/upgrades. They require no previous commits or tags. This requires Git, tar, Docker, the CLI PHP extensions needed by Concrete, Python 3, curl, and unzip. The script starts a disposable MariaDB container and a Concrete instance on loopback. A test-only converter pauses the index after it begins reading the revocable page, so the test can revoke access at a known point and verify both index responses over HTTP.


## Build a release

Use Composer 2.11.4 on PATH for release builds. Composer generates bundled PHP files that can differ between versions. This pin applies only to building archives. Update the builder and workflow together and compare SHA-256 checksums across two builds.

From a clean checkout, run `bash scripts/test-release.sh dist` with a new output directory. The builder reads committed files from HEAD. It requires Python 3, Composer, PHP GD for the icon check and the integration test prerequisites above. The integration test exercises the extracted operator bundle. Check the version in the controller and check the release notes when changing versions.

### Required compatibility matrix

Before creating a release draft, run the following from the package root on the isolated lab host. Use a clean, committed checkout. Set `CONCRETE_COMPATIBILITY` to the trusted platform compatibility checkout with all four verified image manifests and local images. The runner needs Docker, Composer, PHP, Python 3, Git, tar, OpenSSL and unzip.

```sh
bash scripts/release-matrix.sh
bash scripts/release-matrix.sh --check
git add tests/compatibility.txt
```

Review and commit the result with the release PR. Rerun after changing release inputs. The GitHub draft job checks all four results and the Git tree fingerprint of the package, dependency manifests, examples, build scripts and tests. The receipt is a reviewed lab record, not a signed attestation. Documentation-only changes do not invalidate it. PRs still run the ZIP and Composer tests independently. No public workflow connects to the private Docker host.

The runner checks all three archive digests. It logs into a fresh site over loopback HTTP, installs the Dashboard ZIP through the native installation form, checks CSRF rejection, enables delivery alongside an existing llms.txt, checks direct guest GET and HEAD with Pretty URLs off, follows one-result catalogue windows, rejects bad cursors and authenticated enumeration, opts into HTML alternate links, verifies a published edit, excludes and restores the page, checks search exclusion, then disables delivery. During this check the parent of the web root is read-only and the web process cannot launch PHP CLI. After upgrading the operator bundle, it verifies the scheduled Dashboard, active report, index URL and advanced controls. It uses each profile's pinned app image and MariaDB digest, checks Composer and Core identity and tests the native byline. Each installation uses a fresh writable copy, an empty database and a PHP HTTP server sharing only that database's isolated loopback network. No host ports or persistent lab data are used. The existing Nginx, Redis, proxy and browser checks on Staging remain separate.

For verifier changes, test CLI, static and on-demand FPM separately. Record the results alongside the lifecycle receipt.

### Draft and publication

Run **PHP checks** manually on main to prepare a new GitHub release draft after CI succeeds. Review the release notes, include installation and upgrade guidance, verify the uploaded checksums and test the exact archive on isolated Staging before publication. Changing documentation after a draft build does not update attached archives. The operator and developer archives include documentation. Review the target commit and compare their contents before publishing. The workflow refuses to replace an existing draft.

The release test validates the Composer manifest, audits locked dependencies and exercises both the operator ZIP and a private Composer consumer. Use [the release checklist](release-readiness.md) to record results. An existing version or draft requires manual review.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
