# Installation and lifecycle

Use the default site at a dedicated HTTP(S) origin with no subdirectory. Fresh Dashboard ZIP installs use direct delivery. Operators and installations with existing stored settings can continue to use scheduled exports.

Check the [compatibility matrix](compatibility.md) before choosing a bundle.

**Using the published 0.6.5 operator or developer ZIP?** Its bundled README still points to 0.6.4 and its changelog labels 0.6.5 as unreleased. Use the [0.6.5 downloads and checksums](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.5) and the [current installation guide](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/main/docs/installation.md). Keep the 0.6.5 security update.

## Dashboard installation

[Install and verify the Dashboard ZIP](getting-started.md).

## Release bundles

For bundles named `editorial_markdown-<version>.zip`, download the ZIP and `SHA256SUMS` from the same release. Verify the selected file with `sha256sum --ignore-missing -c SHA256SUMS` in a directory containing only these downloads. Extract outside the web root. The operator bundle includes the locked converter and requires no Composer on the target. The `-dev.zip` variant requires the Composer step below. Follow the same configuration steps for both. These are manual installation bundles.

## Private Composer distribution

| Identifier | Use |
| --- | --- |
| `reptilebrain/concretecms-editorial-markdown` | GitHub repository for source, issues and releases |
| `reptilebrain/concretecms-markdown-for-agents` | Composer library name in the root manifest, consumer requirements, path version override, lock and vendor directory |
| `editorial_markdown` | Concrete handle, package directory and package commands |

**Keep the existing Composer identifier.** Existing consumers resolve it by name. The archive builder ships the root manifest and the Composer installation test expects that exact vendor path. A rename would require coordinated changes to consumer requirements, regenerated locks, deployment paths and installation tests. Any migration should be a separate compatibility project with clean and upgrade tests for both names and a rollback to the previous manifest, lock and deployed files. The dependency project under `dependencies/` has its own manifest.

Use sibling directories named `release/` and `consumer/`. Extract the developer ZIP into `release/` and save the JSON below as `consumer/composer.json`.

The library is available from a checkout or extracted developer ZIP as a [Composer path repository](https://getcomposer.org/doc/05-repositories.md#path). It is not registered on Packagist. Set the path and version to match the reviewed bundle.

```json
{
  "repositories": [{
    "type": "path",
    "url": "../release",
    "options": {
      "symlink": false,
      "versions": {"reptilebrain/concretecms-markdown-for-agents": "0.6.5"}
    }
  }],
  "require": {"reptilebrain/concretecms-markdown-for-agents": "0.6.5"}
}
```

Run `composer install --no-dev --no-plugins --no-scripts` and `composer audit --locked` in the consumer. Retain its lock file for deployment. Composer resolves compatible dependencies on the first run. For the operator's exact pinned versions use the operator ZIP instead. Only copy the library's `vendor/reptilebrain/concretecms-markdown-for-agents/editorial_markdown/` directory into Concrete's packages directory. Use the private consumer directory as `$dependencies` in the example, so the autoloader and lock file both come from the consumer. Continue at step 3 of [Install](#install). Composer does not register the package in the CMS.

## Install

1. Copy the `editorial_markdown` directory to the site's Concrete `packages` directory. The package requires Concrete CMS 9.5.5 or newer and PHP 8.2–8.x.
2. Keep the dependency directory and export store outside the web root. The operator ZIP includes installed dependencies. For the developer ZIP, run `composer install --working-dir=dependencies --no-dev --no-plugins --no-scripts`. For a Git checkout, use `--working-dir=runtime` instead and point `$dependencies` in the configuration example to that directory. League HTML to Markdown is MIT licensed.
3. Give the PHP and scheduler processes access to the dependency files and a shared writable private directory for exports. Install the package with `php concrete/bin/concrete c5:package:install editorial_markdown` from the web root.
4. Use the [Dashboard setup](dashboard.md) for a standard installation. For a custom layout, copy [examples/configure.php](../examples/configure.php) to a private location and edit the canonical origin, dependency and store paths, index path, and area profiles. Run it via `php concrete/bin/concrete c5:exec /private/configure.php`. The example enables site-wide selection. Set `use_sitemap` to false and supply `page_id`, `page_type`, and `article_path` for one selected page.

The selected index path must be free. Existing files, pages and routes take precedence. Configure the web server to pass the Markdown and index requests to Concrete. Enable Pretty URLs for site-wide stored delivery. The package queries Concrete directly and works independently of the XML sitemap's location and refresh schedule. Use the same setup for the CLI and web processes and allow `text/markdown` in the server's compression settings if desired.

## Run and verify

Use these commands for scheduled full exports. For **Update changed pages only**, use the [incremental worker](#incremental-queue) instead.

```sh
php concrete/bin/concrete task:export-editorial-markdown --dry-run
php concrete/bin/concrete task:export-editorial-markdown
php concrete/bin/concrete task:export-editorial-markdown --rebuild
```

Run the Task anonymously via the CLI. Configure a schedule through Concrete and have the site scheduler process it.

Verify GET and HEAD with an anonymous client. Check the index, Markdown content type, `no-store`, and empty HEAD bodies. Exercise withdrawal and restore on a development page. While a build runs, valid files from the previous generation remain available. A changed or withdrawn export is withheld before regeneration. The index lists the available entries and remains available while at least one entry passes validation. Use the Task output and the private manifest to find pages the exporter withheld.

## Upgrade, pause and remove

[Review the lifecycle and version notes](upgrading.md).

### Upgrade an existing site

[Back up, upgrade and verify](upgrading.md#upgrade-an-existing-site).

### Pause or uninstall

[Pause publishing or remove the package](upgrading.md#pause-or-uninstall).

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

For a standard site choose **Update changed pages only** under [Content updates](delivery-modes.md). Saving enables the worker configuration and document reader together. Provision the verifier and schedule before enabling this mode.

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

This operator interface adds browsing and full-text search to incremental delivery. It is separate from the [on-demand page list](discovery.md#direct-discovery) and disabled by default. Test it on a single isolated site with Pretty URLs, a canonical origin, incremental document delivery and an up-to-date native Concrete search index. Use a dedicated, unoccupied URL prefix. Confirm that neither the prefix nor its children collide with files, pages, proxy rules or routes. Use a request rate limit at the proxy and disable caching for these endpoints before any public trial.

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

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
