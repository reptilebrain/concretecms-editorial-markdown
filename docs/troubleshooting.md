# Troubleshooting

Test on a synthetic page in a private window. Use **Your links** and the saved canonical domain. Never disable guest checks to make a test pass.

## Missing document

1. Open `/example` as a guest. Check the approved version, publication dates and [Markdown export selection](dashboard.md#page-selection). An unpublished, excluded or restricted document should return an empty 404. A signed-in administrator request cannot establish guest access.
2. If HTML works, check **Main** for readable text. Run [Diagnostics → Markdown coverage](dashboard.md#check-markdown-coverage). It uses saved settings. A Resource page can have text only in **Resource Content**. Review the text before opting in. Custom area profiles can override that choice.
3. Check **Publishing → When a block cannot be converted to Markdown**. A modified Atomik template may no longer match the [reviewed views](supported-blocks.md#atomik-templates). Strict mode withholds the document. Tolerant mode marks gaps only if readable content remains. Verify access to areas, blocks and approved files. A clean coverage report alone cannot prove access.
4. If the problem started after an edit or upgrade, check [background updates](#after-publication). Compare the same direct URL through the origin and CDN. A missing HTML hint alone is inconclusive.

## After publication

In stored mode a newly approved version can invalidate an export immediately. A temporary 404 until a successful export is possible. See [issue #15](https://github.com/reptilebrain/concretecms-editorial-markdown/issues/15). Check the last successful run and pending or failed jobs. For scheduled delivery run a [full export](installation.md#run-and-verify). For incremental delivery check the verifier, [complete a scan and drain the queue](installation.md#incremental-queue). After an upgrade verify the matching converter and [regenerate stored output](upgrading.md). Retest the guest document and index together.

## Missing sections and incomplete lists

Return to **Browse by section** at the [root](discovery.md#experimental-tree-index) after an expired or rejected continuation. Follow **Next pages** even on an empty group. For missing branches check access to the whole ancestor chain and whether a guest-readable child was found within the preview budget. Try **Complete index** on the first root response for an exhaustive document list. A navigation-only parent may have no Markdown URL.

## Response and installation checks

A 503 indicates the service could not complete a check or prepare a response. Respect any `Retry-After` and inspect the failing dependency. A proxy may instead return 429 when a client exceeds its [rate limit](configuration.md#rate-limiting-public-lists). Slow down and compare proxy and origin logs before retrying.

| Symptom | Check |
| --- | --- |
| The package is missing from Add Functionality | Check that the [Dashboard ZIP](installation.md#dashboard-installation) was extracted once and that the package controller is directly under `packages/editorial_markdown/`. |
| Private storage check fails | Confirm the directory above the web root is private and writable by the web user. On restricted hosts ask for a dedicated private directory and use the operator profile. |
| Run export now is missing | Direct delivery converts on request and has no export button. For stored delivery, save with delivery enabled as superuser. Confirm PHP CLI is executable and process creation is allowed. Use the host’s CLI scheduler if these functions are disabled. |
| The export could not be confirmed | Check for a concurrent build, page conversion errors or a run longer than 20 seconds. Review the report timestamp before relying on it. Use a scheduled CLI run for larger exports. |
| Direct catalogue returns 503 | Check PHP Sodium and save the enabled direct settings to initialize the cursor key. Retry from the first page after configuration changes. |
| Direct Markdown returns HTML or 404 | Test a published Main area with supported content while signed out. Copy the [current link](discovery.md#direct-discovery) from **Your links**. Older query-only addresses may serve the cached home page. Without Pretty URLs, verify that the host passes PATH_INFO to Concrete. Check the canonical origin and page selection. |
| Stored Markdown returns HTML or 404 | Try an anonymous request without query parameters. Check the canonical origin, Pretty URLs, web server forwarding and collisions with files, pages or routes. Confirm delivery is enabled and run the task. |
| A Markdown link is missing from HTML | Check the anonymous page source on the canonical URL without query parameters. Check the [discovery rules](discovery.md#check-a-public-response) and try the document directly. A full-page cache hit bypasses package code. A cached HTML response can lack the hint while the Markdown URL works. |
| A page is missing | Check publication dates, guest permissions, sitemap eligibility, explicit exclusions, unsupported blocks and area profiles. Check private logs and the task summary. For stored profiles, rebuild after correcting the source. |
| Stored index returns 503 | A revision may have changed during validation. Honor Retry-After. Check background writes and the warmer. Never serve stale links as a fallback. |
| Stored index is slow | Compare live validation with the [snapshot benchmark](performance.md). Check table sizes, timed permissions and changes to watched files. |
| The converter cannot load | Check CLI and PHP-FPM access to the bundled runtime files or the operator autoloader and matching lock file. Confirm PHP extensions and versions. |
| Changes appear late | Check proxy caching and no-store on GET and HEAD. Test the origin separately. Rebuild after changes and verify that the scheduler uses the same storage. |

If an incremental page returns 404 after switching modes, reopen Dashboard and confirm that the change was saved. Check **Diagnostics**, the selected visitor access check and the worker queue. Verify the [dedicated pool](installation.md#private-fpm-verifier) after an idle period if you use PHP-FPM. A failed check can withhold an export. Keep the checks enabled.

Keep logs and private paths out of public reports. See [security reporting](../SECURITY.md).

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
