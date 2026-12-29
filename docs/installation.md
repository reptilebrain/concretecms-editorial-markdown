# Installation and lifecycle

Use the default site at a dedicated HTTP(S) origin with no subdirectory. Fresh Dashboard ZIP installs use direct delivery. Operators and installations with existing stored settings can continue to use scheduled exports.

## Dashboard installation

The ZIP includes the converter. You need permission to place the package in Concrete's packages folder and a Concrete superuser account.

1. Download `editorial_markdown-<version>-dashboard.zip` and compare the file's SHA-256 digest to the corresponding entry in `SHA256SUMS`. Use a local checksum utility. The ZIP contains one package folder with its production converter.
2. Use your hosting file manager to extract the archive to the site's packages directory. Check for `packages/editorial_markdown/controller.php`. Avoid a second nested directory. [Concrete's manual installation flow](https://documentation.concretecms.org/user-guide/editors-reference/dashboard/add-functionality/installing-extensions-manually) discovers packages already present on disk. No custom ZIP uploader is installed.
3. Sign in as superuser. Under **Extend Concrete → Add Functionality**, click **Install** for **Editorial Markdown**. Delivery starts disabled.
4. Confirm the site's canonical origin in **Sites & Domains**. Pretty URLs may stay off. Open **System & Settings → Automation → Editorial Markdown**. Confirm that the installation checks pass, choose Markdown pages, turn on publishing and save.
5. In a private window, use the links from **Your links**. With Pretty URLs enabled the default direct addresses are `/index.md`, `/llms-index.txt` and `/markdown/pages` for enabled formats. Without Pretty URLs, the server must pass the path following `index.php` to Concrete. Test a public page with a supported content block in Main. For `/blog/example`, use `/index.php/editorial-markdown?editorial_markdown=blog/example.md`. For the site root, use `/index.php/editorial-markdown?editorial_markdown=index.md`. When the server already forwards missing paths to Concrete, `/blog/example.md` can also work.
6. Verify a successful response has type `text/markdown` and `Cache-Control: no-store`. Check exclusion and restoration from a guest session. A shared cache that ignores the query string or no-store is incompatible. Disable delivery until corrected.

Use Markdown document URLs without extra parameters. For list pagination follow the links in the response. Supported path segments use lowercase ASCII letters, digits, underscores and hyphens. The portable URL expects Concrete at the root of its own origin. See [direct addresses and pagination](configuration.md#direct-discovery) for text and JSON list examples. Direct delivery needs no export task or queue. It never writes `llms.txt`. Clear the publishing checkbox and save to pause it. A disabled site may return ordinary HTML for the query URL.

Existing saved profiles keep their original delivery model. Keep the matching package, configuration and private files together for rollback. See [upgrade and removal](#upgrade-pause-and-remove).

## Release bundles

For bundles named `editorial_markdown-<version>.zip`, download the ZIP and `SHA256SUMS` from the same release. Verify the selected file with `sha256sum --ignore-missing -c SHA256SUMS` in a directory containing only these downloads. Extract outside the web root. The operator bundle includes the locked converter and requires no Composer on the target. The `-dev.zip` variant requires the Composer step below. Follow the same configuration steps for both. These are manual installation bundles.

## Private Composer distribution

The library is available from a checkout or extracted developer ZIP as a [Composer path repository](https://getcomposer.org/doc/05-repositories.md#path). It is not registered on Packagist. Create an isolated private consumer directory. In its composer.json, set the path and version to match the reviewed bundle.

```json
{
  "repositories": [{
    "type": "path",
    "url": "../release",
    "options": {
      "symlink": false,
      "versions": {"reptilebrain/concretecms-markdown-for-agents": "0.6.4"}
    }
  }],
  "require": {"reptilebrain/concretecms-markdown-for-agents": "0.6.4"}
}
```

Run `composer install --no-dev --no-plugins --no-scripts` and `composer audit --locked` in the consumer. Retain its lock file for deployment. Composer resolves compatible dependencies on the first run. For the operator's exact pinned versions use the operator ZIP instead. Only copy the library's `vendor/reptilebrain/concretecms-markdown-for-agents/editorial_markdown/` directory into Concrete's packages directory. Use the private consumer directory as `$dependencies` in the example, so the autoloader and lock file both come from the consumer. Continue at step 3 of [Install](#install). Composer does not register the package in the CMS.

## Install

1. Copy the `editorial_markdown` directory to the site's Concrete `packages` directory. The package requires Concrete CMS 9.5.5 or newer and PHP 8.2 or newer.
2. Keep `dependencies` and the export store outside the web root. For a source checkout or developer bundle, install the locked dependency with `composer install --working-dir=dependencies --no-dev --no-plugins --no-scripts`. League HTML to Markdown is MIT licensed.
3. Give the PHP and scheduler processes access to the dependency files and a shared writable private directory for exports. Install the package with `php concrete/bin/concrete c5:package:install editorial_markdown` from the web root.
4. Use the [Dashboard setup](configuration.md#dashboard) for a standard installation. For a custom layout, copy [examples/configure.php](../examples/configure.php) to a private location and edit the canonical origin, dependency and store paths, index path, and area profiles. Run it via `php concrete/bin/concrete c5:exec /private/configure.php`. The example enables site-wide selection. Set `use_sitemap` to false and supply `page_id`, `page_type`, and `article_path` for one selected page.

The selected index path must be free. Existing files, pages and routes take precedence. Configure the web server to pass the Markdown and index requests to Concrete. Enable Pretty URLs for site-wide stored delivery. The package queries Concrete directly and works independently of the XML sitemap's location and refresh schedule. Use the same setup for the CLI and web processes and allow `text/markdown` in the server's compression settings if desired.

## Run and verify

```sh
php concrete/bin/concrete task:export-editorial-markdown --dry-run
php concrete/bin/concrete task:export-editorial-markdown
php concrete/bin/concrete task:export-editorial-markdown --rebuild
```

Run the Task anonymously via the CLI. Configure a schedule through Concrete and have the site scheduler process it.

Verify GET and HEAD with an anonymous client. Check the index, Markdown content type, `no-store`, and empty HEAD bodies. Exercise withdrawal and restore on a development page. While a build runs, valid files from the previous generation remain available. A changed or withdrawn export is withheld before regeneration. The index lists the available entries and remains available while at least one entry passes validation. Use the Task output and the private manifest to find pages the exporter withheld.

## Upgrade, pause and remove

Upgrade the converter alongside the package. Replace the entire Dashboard bundle or deploy the new private dependencies and lock together. Composer consumers need league/html-to-markdown 5.2.8 or newer within 5.x. Review previously omitted Atomik blocks in selected areas before enabling the release. Resource Content remains off by default.

When moving from 0.5.2 or 0.6.0–0.6.3 to 0.6.4, resume the scheduled export or incremental worker after the package update. An unchanged export can remain available while the worker catches up. The reader checks guest access, reconstructs the previous fingerprint with current content and settings, and requires a fresh conversion to match the stored bytes. The 0.6.3 bridge recognizes the released Dashboard and operator dependency hashes. A custom lock change can require regeneration of every document. Changed or unverifiable exports stay unavailable until refreshed. For incremental delivery, allow a full scan and drain the queue. For scheduled delivery, run a full export. Check a public document and its index as a guest before and after the refresh.

When upgrading from 0.5.0 in incremental mode, keep the incremental worker running. Verify both lists and an updated page as a guest before retiring any separate full export job used only for the text index. Scheduled full exports still need their own job.

When upgrading from a version before 0.5.0, review the [new block support](configuration.md#unsupported-blocks). Existing configurations without a saved block policy remain strict, but pages previously withheld because of unsupported blocks may now qualify. Pause publishing if you need to review those pages first. Refresh background exports and the text index before resuming.


### Upgrade an existing site

1. Record your publishing choices and guest URLs. Stop scheduled jobs and workers. Back up the package, configuration, database and private exports together.
2. Keep the installation layout you already use. Replace the package directory with the matching verified bundle. For an operator installation, update the private dependencies and any dedicated verifier script too.
3. Use Concrete’s package update when offered, or run `php concrete/bin/concrete c5:package:update editorial_markdown` from the web root. An update preserves settings and page selections. Avoid uninstalling to upgrade.
4. Clear Concrete’s cache, reopen Dashboard and verify the saved mode. In direct mode, test the links immediately. For stored profiles, [regenerate enabled exports](configuration.md#choosing-a-delivery-mode) and resume the appropriate tasks.
5. Check published and excluded pages while signed out. Confirm that shared caches respect the export policy. For rollback, restore the matching backup together and account for edits made since the backup.

### Pause or uninstall

To pause all formats, clear **Publish the selected formats** and save. This preserves your choices. Private configurations can set `editorial_markdown::pilot.enabled` to false.

**Before uninstalling**, record any explicit **Include** and **Exclude** selections. Uninstallation removes the package's database settings, its Markdown selection attribute and the saved page choices. After reinstalling, restore those choices before enabling exports. In site-wide mode, previously excluded public pages can otherwise appear in Markdown and the index again if they qualify for the sitemap.

Concrete 9.5.5 and 9.5.7 build a deletion query in `DatabaseLoader::clearNamespace()` without executing it. After the native uninstall, the package removes any remaining rows matching its exact namespace and the `pilot` and `delivery` groups. It leaves operator-managed private exports and dependencies on disk. Verify the export addresses are closed before removing private export files. The current implementation uses explicit addresses and controlled delivery. Content negotiation and direct delivery from the web server are outside this version.

Run `php concrete/bin/concrete c5:package:uninstall editorial_markdown` only after recording the selections. Stop scheduled tasks first.

## Incremental queue

Stop workers and back up the database, private store and installed package before changing versions. Use the normal Concrete package update to preserve settings and page selections. The upgrade from 0.3.0 and a clean install create five InnoDB tables in the Concrete database. The database account needs CREATE and DROP for lifecycle operations. The package registers a Concrete task. You must arrange the schedule.

| Table | Contents |
| --- | --- |
| EditorialMarkdownExports | Per-page metadata and private object digests |
| EditorialMarkdownEdges | Reverse dependencies |
| EditorialMarkdownSignals | Coalesced resource changes and expansion cursors |
| EditorialMarkdownJobs | Leases, retry state and failure stages |
| EditorialMarkdownScan | Reconciliation checkpoint for the default site |

A versioned table comment identifies the package schema. A conflicting name stops migration or removal before any queue DDL runs. Investigate the existing table and restore from backup if needed. Never relabel an unrelated table. MariaDB DDL commits implicitly. After an interrupted migration, correct the cause and retry the package update. Existing owned tables, jobs and checkpoints survive a repeated migration.

For an isolated installation, select **Incremental export** in [Dashboard settings](configuration.md#choosing-a-delivery-mode). This enables event capture and switches the public reader together. Before saving, prepare the scheduled tasks and the chosen verifier. After saving, run the worker until the scan wraps, verify the queue and check the enabled formats as a guest. Documents can return 404 during preparation. To stage the queue before changing the reader, follow the separate operator steps below.

For a standard site choose **Update changed pages only** under [Content updates](configuration.md#choosing-a-delivery-mode). Saving enables the worker configuration and document reader together. Provision the verifier and schedule before enabling this mode.

For a staged operator migration, first enable `incremental` in the private `pilot` settings while keeping the stored reader. Review the [configuration example](../examples/configure.php) before running it because it replaces the saved profile. Run the following command as an anonymous CLI process.

```sh
php concrete/bin/concrete task:export-editorial-markdown --incremental
```

Each invocation processes up to 50 jobs within a cooperative five-second budget. A single operation can overrun the budget. Run again to continue. Page updates, approvals, moves, block edits and file title or description changes can signal work. Reconciliation checks for missed changes when the queue drains. The worker tracks internal content links in Main and does not guarantee complete dependency coverage for custom blocks. The incremental worker supplies every enabled format. Before switching back to scheduled full exports, prepare a fresh full build.

### Switch the document reader

This manual switch applies only to staged operator migrations. Skip it when using Dashboard. First finish a reconciliation pass, inspect failed jobs and verify the intended records in the isolated environment. The queue setting controls event capture and the worker. A separate setting controls which reader handles individual Markdown URLs and HTML alternate links. Changing the reader leaves the source fingerprint intact.

In a site-specific Concrete CLI configuration script, after checking the canonical origin as in the configuration example, set the following value.

```php
app('config/database')->save('editorial_markdown::delivery.incremental', true);
```

Check a public document, a restricted document and a newly published edit as a guest. Requests use the path hash and default site, verify the live guest source and private object, repeat verification in a fresh guest context and confirm the same site, page, generation, fingerprint and digest before the final record check. The reader writes no files. Missing, stale, withdrawn or corrupt objects return an empty 404 even when a valid legacy copy exists. The text index and JSON list use the same verified page records. Neither requires a separate build. Paginated discovery requires separate configuration.

Even with paginated discovery disabled, incremental delivery needs process creation and a compatible CLI at `PHP_BINDIR/php` or the [private FPM verifier](#private-fpm-verifier). A failed verification returns an empty 404 for a document. HTML alternate links use only the local availability check. They disclose no document body and do not start a second guest. After fixing storage, requeue a corrupt export to replace it atomically. Withdrawn records retain their dependencies and release their paths for reuse.

To switch back, build a fresh normal generation with the current pilot settings, set the same delivery value to false and verify guest responses. Never point a web server at the private store.

Switch back before stopping the worker. If you also change pilot settings, rebuild the normal generation because its fingerprint includes those settings. Uninstall removes queue state, including pending and failed jobs. Reinstall starts disabled with an empty queue. The private store, including the objects directory, stays under operator control. For rollback, restore the matching database, package and private store together before restarting workers.

### Optional paginated discovery

This operator interface adds browsing and full-text search to incremental delivery. It is separate from the [on-demand page list](configuration.md#direct-discovery) and disabled by default. Test it on a single isolated site with Pretty URLs, a canonical origin, incremental document delivery and an up-to-date native Concrete search index. Use a dedicated, unoccupied URL prefix. Confirm that neither the prefix nor its children collide with files, pages, proxy rules or routes. Use a request rate limit at the proxy and disable caching for these endpoints before any public trial.

The web PHP runtime needs Sodium. The default CLI verifier requires process creation and a compatible PHP CLI at `PHP_BINDIR/php`. The [optional private FPM verifier](#private-fpm-verifier) uses a local Unix socket. Both runtimes must see the same application, default site, permissions, configuration and private storage. Use a random site-local 32-byte key encoded as 64 lowercase hex characters. Supply it through the deployment secret store. Keep the key out of source control. Configure the application in `application/config/editorial_markdown_discovery.php` on the test site.

```php
<?php
return [
    'prefix' => '/markdown',
    'key' => getenv('MARKDOWN_DISCOVERY_KEY'),
];
```

- Browse with `GET /markdown/pages?limit=10`. Optional filters are `parent` (direct children of a visible page ID) and `type` (page type handle).
- Search with `GET /markdown/search?q=sample&limit=10`. Optional `type` works here too. Use one to eight words of letters or digits separated by single spaces, 2–120 characters total. The native full-text query selects candidates. Each term must also occur in the current public title. Body-only matches, stopwords, short words and stale search data can reduce recall.
- Each result has `title`, `url` and `markdown`. Follow `next_cursor` by repeating the filters and limit and adding `cursor`. Stop at null and cap the number of requests. A sparse browse page may be empty and still have a continuation. Cursors expire after 15 minutes. Rotating the key invalidates them.
- Use GET or HEAD without credentials. A bad query or cursor returns 400. A failed verification returns 503 with Retry-After. Check that a known restricted page stays absent while the worker is stopped. Check both endpoints after changing permissions.

Remove the prefix setting and clear Concrete configuration caches to disable the routes. Removing the prefix does not disable the text index. The package does not edit an existing llms.txt.

### Private FPM verifier

The incremental document reader and experimental paginated catalogue share this verifier. The host setting `verifier = fpm` provisions the Dashboard choice and sets its initial default. An explicit Dashboard choice takes precedence. Saving incremental delivery checks a private, content-free response against the site ID, canonical origin and verifier code. The verifier script shipped before this check must be updated before selecting PHP-FPM. CLI remains the default. Choose FPM only on a host with a dedicated local pool and operator access to both runtimes. Static and on-demand are PHP-FPM process manager settings. They use the same package configuration.

1. Copy the matching release's `examples/verify-catalog.php` outside all web roots, for example to `/opt/editorial/verify-catalog.php`. Use a regular read-only file, the same absolute path in both runtimes and no symlinks. Never expose a web route to the script or socket.
2. Set up a separate pool for this site. Use the same application, PHP extensions, database, config, storage and default site as the front end. Supply the actual absolute Concrete public root without a trailing slash. Give both processes access to the site-local discovery key. Pass through only required environment settings. This example assumes the same dedicated site account for both processes and an existing protected runtime directory.

```ini
[editorial-guest]
user = site
group = site
listen = /run/editorial/guest.sock
listen.owner = site
listen.group = site
listen.mode = 0600
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 10s
request_terminate_timeout = 10s
clear_env = yes
env[EDITORIAL_MARKDOWN_ROOT] = /srv/site/public
env[MARKDOWN_DISCOVERY_KEY] = $MARKDOWN_DISCOVERY_KEY
```

For constant traffic try `pm = static` and remove `pm.process_idle_timeout`. Size the pool for memory and concurrency on the target host. Keep it separate from the web pool to prevent waiting on its own workers. The socket grants FastCGI execution privileges. Restrict its parent directory and clients to trusted processes for this site.

3. Start the guest pool and add these entries alongside the existing prefix and key in `application/config/editorial_markdown_discovery.php`.

```php
'verifier' => 'fpm',
'socket' => '/run/editorial/guest.sock',
'script' => '/opt/editorial/verify-catalog.php',
```

4. Update the private script together with the package on every upgrade. Refresh both runtimes and configuration caches. Verify browse, search, withdrawal and restoration with a known test page. Stop the guest pool in isolation and confirm a normally public incremental document returns an empty 404 and a nonempty listing gives 503. Restart it and repeat. Unknown verifier names and failed verification stop delivery. There is no automatic transport fallback.
5. To roll back, first confirm the CLI prerequisites, switch to `'verifier' => 'cli'`, refresh configuration and check both endpoints before retiring the extra pool.
