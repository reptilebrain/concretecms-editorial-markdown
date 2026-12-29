# Release readiness

## 0.6.5

[Released 29 December 2026](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.5). The [compatibility matrix](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/v0.6.5/tests/compatibility.txt) passed on Concrete CMS 9.5.5 through 9.5.8 with PHP 8.4.27. Each profile included an upgrade from 0.6.4 with the operator converter changing from 5.2.8 to 5.2.10. The tests covered changed and unchanged exports and guest access revocation.

A separate Dashboard upgrade on Concrete 9.5.8 verified 1,000 existing exports before regeneration and 1,000 ready exports afterwards. Content digests were unchanged on that fixture. See the [upgrade guide](upgrading.md) for documents that change during conversion.

## 0.6.4

The [compatibility matrix](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/v0.6.4/tests/compatibility.txt) passed on Concrete CMS 9.5.5 through 9.5.8, including upgrades from 0.6.3 using the new operator dependencies. A separate Dashboard upgrade on 9.5.8 exercised the change from converter 5.2.7 to 5.2.8 with the same server processes.

On Atomik Full 9.5.8 with Resource Content enabled, direct and incremental delivery returned identical Markdown for 21 of 24 pages. The blog landing page, document library and search page returned empty 404 responses. All 19 indexed documents were reachable through the incremental tree. The checks covered file access revocation and restoration, area selection, missing content warnings and navigation through the blog section.

## 0.6.3

Upgrade from 0.6.2 with a running server. Verify unchanged phone links before reconciliation. Import two approved files and check numeric and UUID links, including a link that targets a different file from its image. Revoke guest access to each file separately. Require empty 404 responses and immediate removal from the complete index for every affected document. Restore access and compare the original Markdown bytes before running another export.

## 0.6.2

Upgrade from 0.6.1. Before reconciliation, check an unchanged static HTML block, a changed phone link and revoked file access. Only the unchanged document should remain available. Regenerate and verify the phone link, named entities, tables and comment removal. Check hidden and unsupported blocks under both policies. Verify the complete index link in generated discovery and the initial root, its absence on subsequent groups and child sections, and live guest revocation.

## 0.6.1

Upgrade from 0.6.0. Before the worker runs, verify guest revocation and check that unchanged documents remain available. Documents whose Markdown changed must stay unavailable until regenerated. Check numeric and UUID picture references, linked and native images, caption spacing and inline code. Revoke file access and verify empty 404 responses, then restore it and compare the published bytes.

## 0.6.0

Upgrade from 0.5.2 with a running web server. Check that unchanged exports work before the next worker run and that guest revocation takes effect immediately in both export modes. Verify that reconciliation renews the fingerprint without changing the document. Check the first 50 candidates, the next page, a hidden parent, an empty first group and the link to the complete index. Verify that an existing `llms.txt` stays intact. Check Dashboard review progress, pause, resume and reset on desktop and mobile.

## 0.5.2

Verify that changing a page selection without replacing its page version updates the on-demand document, text index and JSON list. Check that temporary request cache cleanup preserves the outer cache and that either preloaded group entry prevents partial writes. Repeat guest revocation and restoration checks with CLI and PHP-FPM.

## 0.5.1

Check the text index and both JSON route configurations against incremental documents before and after queue processing. Verify pagination, guest revocation, restoration and verifier downtime. Confirm that a table with 65,536 rows still permits snapshots and that 65,537 rows force live validation. Compare index contents with live validation and test concurrent permission changes.

## 0.5.0

Check the default tolerant policy on a new Dashboard configuration and the strict fallback on upgrade from 0.4.3. Verify that strict mode omits partial pages from both lists. Review newly supported blocks, custom mappings, ignored Search blocks and mixed HTML. Check guest access after revoking page, block and file permissions.

## 0.4.3

Check direct route ownership, unsupported blocks, media conversion and preservation of page selections on upgrade. Verify both legacy and English exclusions before publishing.

## 0.4.2

Check the package icon on fresh installation and upgrade from 0.4.1. Compare two independent builds using the pinned Composer version.

## Required version matrix

The [development test scope](development.md#choosing-which-concrete-versions-to-test) covers day-to-day work. Before creating a release draft, run the [compatibility matrix](development.md#required-compatibility-matrix) on clean installations of Concrete CMS 9.5.5, 9.5.6, 9.5.7 and 9.5.8. The pinned 9.5.6 distribution reports 9.5.5 internally. Compare its Composer revision with the expected version before accepting the result.

Run `bash scripts/release-matrix.sh --check` from a source checkout. The receipt in `tests/compatibility.txt` must match the committed inputs. Check the following before publishing.

- Verify fresh installation, upgrades, saved settings, uninstallation and reinstall.
- Exercise all three delivery modes, guest access, catalogue pagination and queue recovery.
- Verify that newly rendered private HTML can advertise the document. Full-page cache hits bypass package loading and omit the link. Verify revocation at the document URL.
- Check the ZIP and Composer tests, PHP syntax, PER-CS and the dependency audit on the release commit.
- Review the draft, download all archives, compare SHA-256 digests and install the exact builds on isolated staging. Repeat withdrawal tests through a representative proxy.

## Operational note

Earlier tests with a two-second PHP-FPM idle timeout intermittently withheld an expected document on 9.5.7. The cause remains open. Test a cold request after the configured idle timeout and verify the Dashboard save redirect when switching modes. Keep guest checks enabled.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
