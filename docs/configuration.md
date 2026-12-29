# Configuration

## Dashboard

Open **Dashboard → System & Settings → Automation → Editorial Markdown** as the Concrete superuser. Delivery starts disabled. New [Dashboard ZIP](installation.md#dashboard-installation) installations convert the Main area on demand. Page title and form blocks are skipped. Configure the canonical origin and enable delivery. Use the front controller link shown on the settings page for sites without Pretty URLs.

### Reading the Dashboard

- **Overview** shows the saved choices and server checks. A selected format may still need a successful export.
- **Publishing** lets you pause all formats or choose any combination. Save with all three formats unchecked to stop publication.
- **Content updates** controls when the selected formats are prepared.
- **Server information** reports available visitor access checks. The heading changes to **Advanced settings** when you can choose a verifier or adjust saved index checks.
- **Your links** shows the configured addresses. Test them in a private window. The home page needs supported public content. Copy the optional entry to an existing `llms.txt` yourself.
- **Diagnostics** contains checks, export history, rebuild controls and pending updates where applicable.

### Choosing what to publish

| Markdown pages | Website content index | What visitors get |
| --- | --- | --- |
| On | On | Markdown pages and a text list linking to them |
| On | Off | Markdown pages without a text list |
| Off | On | A text list linking to original HTML pages |
| Off | Off | Only the optional JSON list, if selected |

**Page list for apps (JSON)** works independently. Each result includes a title and an HTML URL. With Markdown pages enabled, it also includes a `markdown` URL. Turning off pages disables automatic HTML discovery and skips Markdown conversion for the lists. Guest checks, content eligibility and file checks still apply. The private export can contain metadata for validation. No public metadata object is served as a document.

Direct delivery offers a [paginated text list](#direct-discovery). Follow the next link in the text or the HTTP Link header. The home page document uses `index.md`. Both front controller lists require PHP Sodium and use separate cursor scopes. Stored profiles retain their chosen text path. Selecting JSON on a scheduled profile enables the front controller list. Incremental profiles use their configured discovery routes if provisioned. Save and regenerate stored exports after upgrading or changing the formats. Existing installations retain their previous public routes until configured.

### Choosing a delivery mode

Open **Content updates** to see which modes this host can run. Unavailable choices remain visible with a reason and a suggested fix. Reload the page after correcting the host configuration. These checks run in the administrator Dashboard. They do not start an export, create storage, change the selected mode or run on public traffic.

- All modes need a canonical site URL and readable converter dependencies.
- **When requested** works when web PHP cannot start processes and the host has no private pool.
- **On a schedule** also needs Pretty URLs and private writable storage. If no directory is configured, Dashboard checks whether it can create one beside the web root. The host can run an external CLI scheduler even if the web process cannot start PHP CLI. Confirm that schedule separately.
- **Update changed pages only** adds a live guest verification requirement. Dashboard checks the CLI process functions and executable before probing CLI. It probes PHP-FPM only when a private pool has been configured. A working verifier does not prove that the incremental worker is scheduled.

If the saved verifier fails, Dashboard flags the installation and keeps the saved selection visible. Restore that verifier, explicitly select a verified replacement, or pause delivery by clearing **Publish the selected formats** and saving. The server rechecks the requested mode and verifier when enabling delivery.

| Mode | Public documents | Index | Extra verification |
| --- | --- | --- | --- |
| On demand | Generated on each guest request | Optional text and JSON lists | A second read in the current request |
| Scheduled export | Validated private generation | Optional text and JSON lists | Live checks in the web process |
| Incremental export | Individual private objects | Optional text and JSON lists | Independent guest via PHP CLI or a dedicated PHP-FPM pool |

Choose **Content updates → Update method** and save. This applies to site-wide profiles. Legacy single-article profiles keep their current mode. On demand needs no server changes. The other modes require Pretty URLs, writable private storage and scheduled tasks. Switching profiles can invalidate exports immediately. Plan the switch during a maintenance window, keep the old profile and storage for rollback, and verify as a signed-out guest.

For incremental delivery, provision the [worker](installation.md#incremental-queue) first. Schedule the incremental task. After saving, run the worker until one complete scan has finished with no queued or failed jobs. Check the selected documents and lists as a guest. They share the same queue and need no separate build.

**Visitor access checks** applies only to incremental delivery. PHP CLI is the default unless the operator has configured a [dedicated PHP-FPM verifier](installation.md#private-fpm-verifier). Update the private script together with the package. The host controls the pool, socket, script and key. Saving tests the requested backend against the current site and package before committing the selection. Failure leaves the previous selection in place. If the pool goes down later, documents are withheld. Select a working verifier explicitly or pause delivery. Neither static nor on-demand pool management can be changed here.

## Direct discovery

Use the exact URLs in **Your links**. The home page document and the list of pages are different resources.

| Enabled format | Pretty URLs on | Pretty URLs off |
| --- | --- | --- |
| Home page | `/index.md` | `/index.php/editorial-markdown?editorial_markdown=index.md` |
| Page at `/example` | `/example.md` | `/index.php/editorial-markdown?editorial_markdown=example.md` |
| Website content index | `/llms-index.txt` | `/index.php/editorial-markdown?editorial_markdown=index` |
| Page list for apps | `/markdown/pages` | `/index.php/editorial-markdown?editorial_markdown=pages` |

Without rewriting the server needs PATH_INFO support. Older query-only links can hit Concrete’s cached home page before the package runs. Avoid collisions with pages, files and routes. To keep an existing `llms.txt`, copy the optional entry from **Your links** into it yourself.

Both on-demand lists require PHP Sodium. Save with publishing enabled to initialize the private cursor key. Individual Markdown documents work independently of Sodium. When the JSON list is enabled, successful direct Markdown responses can advertise it through an HTTP Link header with `rel="index"`.

The text index includes a **Next pages** link when more candidates remain. JSON returns `results` with `title` and `url` for HTML. The `markdown` field appears only when Markdown pages are enabled. Request a smaller batch with `/markdown/pages?limit=10` or `/index.php/editorial-markdown?editorial_markdown=pages&limit=10`. The default and maximum are 25.

Follow the HTTP Link with `rel="next"` even after a short or empty batch. For JSON, stop when `next_cursor` is null. Each cursor expires after 15 minutes and is bound to the origin, route and parameters. Restart from the first page after expiry. Each request reads current state, so a traversal is not a frozen snapshot.

**Help apps find Markdown from your web pages** is off by default. It adds a machine-readable `<link rel="alternate" type="text/markdown" href="…">` to eligible anonymous HTML GET responses. It keeps the original Cache-Control policy. Discovery skips reusable HTML, including public responses with a freshness lifetime. It runs only for no-store or private responses requiring revalidation. It removes validators and the previous content length when inserting a link. Keep this option off if a proxy overrides origin cache directives.

Direct delivery uses Concrete's expensive cache for a successful conversion fingerprint per canonical URL for up to one hour. No Markdown, permissions or eligibility decisions are saved there. A hit skips final HTML-to-Markdown conversion. It still reads the source twice, checks permissions and compares current settings. A changed fingerprint, eviction or unavailable cache requires conversion again. Actual Markdown requests still generate a fresh document. Scheduled and incremental delivery continue to validate existing exports.

From 0.4.1, enabling full-page caching site-wide allows discovery on freshly rendered responses that meet the rules above. Concrete saves the original HTML before the middleware adds the link. A full-page cache hit returns before packages load and carries no package-generated link. For consistent links on a particular page, disable full-page caching for that page and purge its existing copy. Other pages can keep using the cache.

Existing Link headers, duplicate Markdown hints and signed-in requests suppress injection. Search exclusion suppresses discovery. Use the export exclusion attribute or guest permissions to restrict document access.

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

![Publishing options and read-only server information when background processing is unavailable](images/dashboard.png)

## Private configuration

Edit a private copy of [configure.php](../examples/configure.php). Review the origin, readable areas, index path, store and dependency paths before running it. The example writes settings under `editorial_markdown::pilot` and enables delivery. Use `enabled => false` to pause. Choose a free index path such as `/llms.txt` or `/llms-index.txt`. Existing static files or routes take precedence.

## Page selection

The **Markdown export** attribute is available in Concrete's page attributes. **Automatic** is the default when no value is set. It follows Concrete's sitemap eligibility rules in site-wide mode. **Include** can select a guest-readable published page outside the sitemap rules. **Exclude** withholds the page from Markdown delivery and the index as soon as the change is published. The attribute applies only to Markdown. Guest permissions and publication checks still apply to every export. For configurations that retain the original pilot page, selecting **Automatic** explicitly returns that page to the native sitemap rules.

Choose the value in the individual page's properties and publish the change. The Dashboard screenshot shows the installed attribute definition for reference. Leave its global options in place.

<details>
<summary>View the page attribute definition in Concrete 9.5.7</summary>

Earlier releases used Swedish labels. Upgrading keeps the existing option IDs and page choices. Concrete translates the English option values through its SelectAttributeValue context.

![Legacy Markdown-export attribute with Automatisk, Inkludera and Exkludera options](images/options.png)

</details>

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

Set **When a block cannot be converted to Markdown** under Publishing. The same policy applies to direct delivery and background exports. Run a fresh export or a complete incremental scan after changing a stored profile.

- **Tolerant** keeps readable sections in order. Consecutive unmapped blocks share one generic notice. A readable section separates notices. Each block remains in the verification inputs and Dashboard still reports unsupported types per page. Readers can follow the original article link at the top of the document. No block handle, settings or rendered output are included. A notice alone cannot qualify a page for publication.
- **Strict** withholds a page containing any unmapped editorial block. The Markdown URL returns 404 and the page is omitted from the Markdown index and JSON list.

New Dashboard configurations start in tolerant mode. Existing configurations without the `unsupported_blocks` key remain strict. Set the key to `'tolerant'` or `'strict'` for programmatic configuration. Review the additional pages that could become available before opting in.

Permission checks precede both omission and explicit ignores. Failed checks, unavailable required files, broken converter mappings and conversion exceptions still withhold the document. Explicitly ignored blocks such as Page Title and Legacy Form do not receive notices. Custom views of these additional blocks and randomly ordered Page Lists follow the unsupported block policy unless you register a converter.

The standard HTML block accepts balanced paragraphs, headings, lists, quotes, code, emphasis, links, plain div or span wrappers and simple tables with captions, row groups and cells. Use quoted attributes and complete character references such as `&aring;`, `&nbsp;` or `&#197;`. Both `<br>` and `<br/>` work. Ordinary HTML comments are discarded.

- Links accept `href`, `target` (`_blank` or `_self`) and combinations of `noopener`, `noreferrer` and `nofollow` in `rel`. Native Concrete page and file references retain the same guest checks as Content blocks.
- In both Content and HTML blocks, `tel:+46 8 123` and `tel:+46%208%20123` become `tel:+468123`. Keep extensions numeric, for example `;ext=12`.
- Supported presentation classes are `lead`, `text-start`, `text-center`, `text-end`, `text-left`, `text-right`, `table`, `table-striped`, `table-bordered`, `table-hover` and `table-sm`. Use these only for public content. Markdown cannot reproduce your theme's CSS.

Scripts, forms, embeds, conditional comments, images, unknown classes, styles and hidden elements still make the entire HTML block subject to the selected unsupported-block policy. Use an Image block for images or register a reviewed converter for custom HTML. Dashboard applies the same checks.

Search is skipped by default after checking block access. It produces no omission notice and cannot qualify a page on its own. An explicit `block_converters` mapping for `search` overrides the default. An explicit `ignored_blocks` entry always takes precedence. Custom blocks retain their existing mappings and fallback policy.

Google Map links to Google Maps using the coordinates exposed by the standard template. The link uses the public title or “Google Maps” when no title is set. The converter makes no external requests and omits the saved address. Horizontal Rule becomes a Markdown thematic break. Separators alone do not qualify a page for export.

Atomik support covers the stock Feature stacked and stacked primary views, Feature Link, Testimonial circle and hero, and Page List blog entry grid and resource list. The converter checks the resolved files against the reviewed Concrete 9.5.8 originals. Modified views require a separate converter. Cards link to guest-visible pages using the matching stock summary template. Resource cards include descriptions. Blog cards omit descriptions. Forms, icons and card thumbnails are omitted. Enabling Resource Content remains a separate choice for the documents behind the links.

Atomik media support covers Hero Image (offset title), Gallery (standard and logos), and Image Slider (standard and hero slider) in selected areas. The regular gallery includes captions and hover text. Logos omit both. These adapters do not add File Manager descriptions or custom metadata. The guest must be able to view every included file and its approved version. A revoked file can temporarily withhold multiple documents and their index links, including an entire tree branch when its parent is withheld. Restore access or remove the reference and refresh the export. Page Header is not selected automatically. Forms, boards and document libraries still require the HTML site.

Page List uses the first batch of guest-visible entries and respects the name, description and truncation settings. It skips aliases and explicitly excluded pages. A change to a listed page can invalidate a stored document containing the list. That document may return 404 until a background export refreshes it. Rebuild stored exports after upgrading.

## Review Resource pages

**Publishing → Include Resource Content** is off by default. Review the content first.
Enabling it appends only the local **Resource Content** area on pages of type
`resource`. Resource Data, title and thumbnail areas remain outside this choice.
An explicit path profile takes precedence. A configured type profile or an
existing global selection of Resource Content removes the Dashboard choice.
To undo the selection, choose **Use selected areas only** and save.
Changing this option alone keeps exports with the same selected areas available.
Refresh stored exports after either change. Existing guest checks apply to
the page, areas, blocks and referenced files.

## Check Markdown coverage

Open **Diagnostics → Markdown coverage** and choose **Check next 25 pages** for one group or **Check all remaining** to continue automatically. **Pause** stops after the current group, including its visitor checks. Resume with either button. **Start over** clears the report. Keep this tab open. Reloading or leaving the page clears the results.

This superuser report counts candidate pages at the start. Progress includes skipped pages and errors, which are listed separately. It counts each flagged page once, including Resource pages with blocks in an unselected Resource Content area. The total can change if pages are added or removed during the review. Without JavaScript, each submission reports a single group.

The check uses saved settings and approved page versions, including selected layout areas. It skips ignored blocks and treats a configured adapter as mapped. It does not run adapters as the administrator.

Each affected row shows the page name, path, block names and technical handles. Strict mode identifies pages withheld by policy. In tolerant mode the browser requests each affected Markdown URL in turn, without cookies, using the current website origin. A returned omission notice indicates partial conversion. A 404 means the document is unavailable. Failed checks remain unverified. A missing notice can mean the stored export has not caught up. The check does not publish changes or run a background job.

The area warning checks placements, without reading the unselected text. It does not inspect arbitrary custom area names. A listed page can be restricted or contain no readable text. After changing a block or adapter, update any stored exports and check the pages again.

## Rate limiting public lists

On large incremental sites, prefer section browsing for targeted discovery. Test the experimental tree on staging first. A complete incremental index verifies the whole site on each request. The private FPM verifier can reduce process overhead.

- At the reverse proxy or CDN, give the complete index its own budget. Match the configured index path (default `/llms-index.txt`) separately from section requests with `tree`. Include the fallback route with `editorial_markdown=index` where applicable.
- Give section browsing and `/markdown/pages` a separate, higher budget for sequential pagination. Cover the fallback `editorial_markdown=pages` route too. Count GET and HEAD. Group requests by trusted client address and route, ignoring cursor values when counting. Add an overall concurrency limit based on available PHP workers.
- Start in observation mode. Measure ordinary browsing bursts, complete-index latency and worker saturation before enforcing limits. Return HTTP 429 with `Retry-After` when a client exceeds its budget. Check that normal pagination still works.
- Preserve `no-store` and bypass shared caches. Test withdrawal and immediate revocation before regeneration. Rate limiting must leave guest checks in place.

## Experimental tree index

With incremental delivery, guest Markdown pages and the text index enabled, try
`/llms-index.txt?tree=@` on a test site. This requires Pretty URLs, the default
index path, a canonical site URL, a catalogue key and PHP Sodium. The regular
`/llms-index.txt` still returns the complete index.

In Dashboard, select **Update changed pages only**, enable Markdown pages and the
website content index, and set its address to `/llms-index.txt`. Save, run a
complete scan and open **Your links → Browse by section** as a guest. The JSON
list can stay off.

If you maintain `/llms.txt`, copy **Section index entry for /llms.txt** into
your file. Keep the complete index entry if you want to offer both. If the
address is free, you can instead select **Publish links to both indexes at
/llms.txt** and save. This optional response is generated on demand. No file
is created or edited. Uncheck the option to stop serving it. Leave it off
if a proxy handles the address. Test both links in a signed-out window.

Follow **Explore** to browse the direct children of a page, or **Read page** to
open its Markdown. For example, `/llms-index.txt?tree=products/cameras` shows
the path from the home page to Cameras and lists its children. The site tree
determines the hierarchy. Menus and Page List blocks do not change it.

A document title links to its Markdown. A public section without readable
blocks can appear as a plain title with **Explore** when it has a verified
child document. Such sections have no **Read page** link and add no document
to the complete index. **Explore** appears only after a child
passes both guest checks. For a useful preview, give each section a short page
description in Concrete. The index uses up to 140 characters of plain text.
The extra check considers up to 50 child candidates shared across the current
group. If no public child is confirmed within that budget, the section link
may be missing even when public pages exist further down. For exhaustive discovery, follow **Complete index** on the first root response. Subsections and continuation responses omit that link. Each request still checks guest access.

The home page and each ancestor must pass both guest checks. A denied,
excluded or unpublished ancestor blocks the branch. A failed check on an
existing export cannot be used to turn it into a navigation link. A child with independent permissions
can still have its own public Markdown document. Branches support up to eight
path segments. Each branch automatically groups its children in page ID order, with up to 50
candidates per response. For example, 51 eligible children give two groups of 50
and 1. Guest checks can shorten either group. A continuation stays in its own
branch and repeats the breadcrumb trail.
Follow **Next pages** even when a batch is empty. The continuation expires after
15 minutes and only works for that branch and configuration. Configure any
shared proxy to respect no-store and preserve the query string.
