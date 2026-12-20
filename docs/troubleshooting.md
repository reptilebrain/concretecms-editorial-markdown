# Troubleshooting

| Symptom | Check |
| --- | --- |
| The package is missing from Add Functionality | Check that the [Dashboard ZIP](installation.md#dashboard-installation) was extracted once and that the package controller is directly under `packages/editorial_markdown/`. |
| Private storage check fails | Confirm the directory above the web root is private and writable by the web user. On restricted hosts ask for a dedicated private directory and use the operator profile. |
| Run export now is missing | Direct delivery converts on request and has no export button. For stored delivery, save with delivery enabled as superuser. Confirm PHP CLI is executable and process creation is allowed. Use the host’s CLI scheduler if these functions are disabled. |
| The export could not be confirmed | Check for a concurrent build, page conversion errors or a run longer than 20 seconds. Review the report timestamp before relying on it. Use a scheduled CLI run for larger exports. |
| Direct catalogue returns 503 | Check PHP Sodium and save the enabled direct settings to initialize the cursor key. Retry from the first page after configuration changes. |
| Direct Markdown returns HTML or 404 | Test a published Main area with supported content while signed out. Copy the [current link](configuration.md#direct-discovery) from **Your links**. Older query-only addresses may serve the cached home page. Without Pretty URLs, verify that the host passes PATH_INFO to Concrete. Check the canonical origin and page selection. |
| Stored Markdown returns HTML or 404 | Try an anonymous request without query parameters. Check the canonical origin, Pretty URLs, web server forwarding and collisions with files, pages or routes. Confirm delivery is enabled and run the task. |
| A Markdown link is missing from HTML | Check the anonymous page source on the canonical URL without query parameters. Check the [discovery rules](configuration.md) and try the document directly. A full-page cache hit bypasses package code. In 0.4.0, enabling the site-wide page cache suppresses links even on a miss. |
| A page is missing | Check publication dates, guest permissions, sitemap eligibility, explicit exclusions, unsupported blocks and area profiles. Check private logs and the task summary. For stored profiles, rebuild after correcting the source. |
| Stored index returns 503 | A revision may have changed during validation. Honor Retry-After. Check background writes and the warmer. Never serve stale links as a fallback. |
| Stored index is slow | Compare live validation with the [snapshot benchmark](performance.md). Check table sizes, timed permissions and changes to watched files. |
| The converter cannot load | Check CLI and PHP-FPM access to the bundled runtime files or the operator autoloader and matching lock file. Confirm PHP extensions and versions. |
| Changes appear late | Check proxy caching and no-store on GET and HEAD. Test the origin separately. Rebuild after changes and verify that the scheduler uses the same storage. |

If an incremental page returns 404 after switching modes, reopen Dashboard and confirm that the change was saved. Check **Diagnostics**, the selected visitor access check and the worker queue. Verify the [dedicated pool](installation.md#private-fpm-verifier) after an idle period if you use PHP-FPM. A failed check can withhold an export. Keep the checks enabled.

Keep logs and private paths out of public reports. See [security reporting](../SECURITY.md).
