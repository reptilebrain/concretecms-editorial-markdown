# Configuration reference

For site owners, start with the [Dashboard guide](dashboard.md). The storage, adapter and proxy options below are for operators.

## Dashboard

[Publishing controls](dashboard.md).

## Reading the Dashboard

[Find saved settings and checks](dashboard.md#reading-the-dashboard).

## Choosing what to publish

[Choose formats](dashboard.md#choosing-what-to-publish).

### Choosing a delivery mode

[Compare update methods](delivery-modes.md).

## Direct discovery

[Addresses, pagination and cache behavior](discovery.md#direct-discovery).

## Stored delivery

The web server and anonymous CLI scheduler must use the same private files. For a new operator installation with a dedicated site directory, arrange the verified operator bundle as follows. Keep the parent directory under trusted operator control. Never share these locations between sites.

```text
site/
  editorial-markdown/
    dependencies/    # Read-only converter, vendor and composer.lock
    exports/         # Private, writable by web and scheduler
  public/            # DIR_BASE
    packages/editorial_markdown/
```

Install via Concrete's Add Functionality page or CLI. Configure a canonical origin and Pretty URLs. Check the diagnostics, select a free lowercase path ending in `.txt`, enable delivery and save. Use live validation initially. The default profile selects sitemap pages and the Main area, skipping page title and form blocks. Review the selected areas before enabling. For other paths, adapters or storage locations, provision the private configuration below. The Dashboard retains existing profiles and paths. A saved snapshot selection takes precedence over the site fallback setting.

If you already maintain `/llms.txt`, the Dashboard suggests `/llms-index.txt` when available. It only preselects a suggestion when no path has been saved. If both paths are occupied, choose a different lowercase `.txt` path. The Dashboard checks files, symlinks, Concrete pages and routes again when enabling delivery. It cannot detect paths served only by a reverse proxy. After saving and exporting, verify the public index and copy the generated Markdown line into your existing `/llms.txt`. The package does not edit that file.

Saving configuration can invalidate existing export fingerprints. **Queue a full rebuild** requests a fresh conversion at the next anonymous CLI export. Use **Run export now** or a working [scheduler](installation.md#run-and-verify). Repeated requests coalesce. A dry run leaves the request pending. Disabling delivery stops serving exports and pauses scheduled builds even if storage is unavailable.

The last export report shows UTC time, counts and duration. Withheld pages describe the active generation. A site may also have pages omitted by sitemap selection before conversion. The report and request reside in private storage and survive uninstall with the exports. Remove them when retiring a store. The Dashboard never accepts executable paths or adapter classes.

## Private configuration

Edit a private copy of [configure.php](../examples/configure.php). Review the origin, readable areas, index path, store and dependency paths before running it. The example writes settings under `editorial_markdown::pilot` and enables delivery. Use `enabled => false` to pause. Choose a free index path such as `/llms.txt` or `/llms-index.txt`. Existing static files or routes take precedence.

## Page selection

[Include or exclude a page](dashboard.md#page-selection).

## Export task

Under **Dashboard → System & Settings → Automation → Tasks**, check that **Export Editorial Markdown** appears. Run it from the CLI as described in the [installation guide](installation.md).

![Export Editorial Markdown in the Dashboard task list](images/export.png)

## Areas and metadata

Area profiles define the readable areas in page order, by path or by page type. Content and Image are supported. FAQ, YouTube, File, Page List, Feature, Testimonial, Google Map and Horizontal Rule also work with their default core views. Explicit converter mappings take precedence for these blocks and can add support for approved page attributes and custom layouts. Register an adapter implementing `BlockConverter` and optionally load it from a trusted private file using `adapter_autoload`. Review dynamic dependencies and file permissions in every adapter before enabling it. Add forms and purely navigational blocks to the ignore list only when they should be left out of the export. For public landing pages that intentionally have no editorial blocks, list their exact paths under `metadata_only_paths` to allow a metadata-only export.

For the article author, configure `public_author_attribute` to read an editorial page attribute. If that value is empty, the exporter uses the page owner's display name only for page type handles explicitly listed in `public_author_page_types` (default `[]`) or when a guest-visible Page Title block uses the core or Atomik byline template. Only opt in page types whose public theme already displays the owner as author. This setting applies to every exported page of those types, even when it has no byline block. Image credits are independent of this author. Image blocks use the approved file title and description where available. To expose additional published file attributes, set `public_image_attributes` with field names such as `alt`, `creator`, `copyright`, and `license` mapped to your attribute handles. Adapters can call `EditorialHtml::imageFigure()` with explicit block values and their own mappings. Keep administrative or contact fields out of those mappings.

Concrete can store a link around a picture as `/download_file/view_inline/<id>`. The exporter accepts a positive numeric file ID or a UUID on the canonical site, including the `/index.php/` form. It checks guest access and the approved file version for the link and the picture separately. After correcting an inline file link or upgrading from 0.6.2, retry any previously failed export in Dashboard and run the export task.

## Index snapshots and prewarming

For scheduled full exports only, the optional MariaDB setting `index_snapshot` reuses a previously verified set of index links. The index still checks the active export files, route collisions, database state, and publication time boundaries. A different state causes live validation on the next request. The existing Task regenerates article files, and individual Markdown URLs continue to use live validation.

To prewarm the index, place `examples/warm-index.php` outside the web root and run it periodically with Concrete's `c5:exec` in a fresh anonymous CLI process. Set `EDITORIAL_MARKDOWN_WARM_ORIGIN` to the canonical site origin. The warmer refreshes a missing or outdated snapshot using the same validation as an index request. Keep the export Task scheduled separately. Public requests still check the live revision before using a warmed snapshot.

Enable this only for an integration whose inputs come from the site's database and reviewed code. The revision covers database tables other than Concrete's log, session, and query log tables. List the integration's code and configuration inputs in `index_snapshot_files`. Use live validation for adapters that depend on external inputs or runtime bookkeeping. Timed permissions and an unavailable revision also fall back to live validation. If the state changes during validation, the request can use an independently verified snapshot for the new revision. If none is available, the index responds with `503 Service Unavailable` and `Retry-After`. The private snapshot is independent of the public `no-store` policy.

Read the [benchmark and snapshot limits](performance.md) before enabling this option.

## Unsupported blocks

[Strict and tolerant conversion and supported views](supported-blocks.md#unsupported-blocks).

## Review Resource pages

[Select Resource Content](dashboard.md#review-resource-pages).

## Check Markdown coverage

[Run Diagnostics](dashboard.md#check-markdown-coverage).

## Rate limiting public lists

On large incremental sites, prefer section browsing for targeted discovery. Test the experimental tree on staging first. A complete incremental index verifies the whole site on each request. The private FPM verifier can reduce process overhead.

- At the reverse proxy or CDN, give the complete index its own budget. Match the configured index path (default `/llms-index.txt`) separately from section requests with `tree`. Include the fallback route with `editorial_markdown=index` where applicable.
- Give section browsing and `/markdown/pages` a separate, higher budget for sequential pagination. Cover the fallback `editorial_markdown=pages` route too. Count GET and HEAD. Group requests by trusted client address and route, ignoring cursor values when counting. Add an overall concurrency limit based on available PHP workers.
- Start in observation mode. Measure ordinary browsing bursts, complete-index latency and worker saturation before enforcing limits. Return HTTP 429 with `Retry-After` when a client exceeds its budget. Check that normal pagination still works.
- Preserve `no-store` and bypass shared caches. Test withdrawal and immediate revocation before regeneration. Rate limiting must leave guest checks in place.

## Experimental tree index

[Enable and browse sections](discovery.md#experimental-tree-index).

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
