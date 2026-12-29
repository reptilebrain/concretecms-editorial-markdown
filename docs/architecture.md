# Architecture

Concrete owns publication state, content and access decisions. Fresh Dashboard installations default to direct delivery. Existing profiles without a delivery mode keep stored delivery.

## Direct delivery

ExportMiddleware accepts anonymous GET and HEAD requests. It resolves [dedicated routes](discovery.md#direct-discovery) or a front controller path and strictly validated query. ArticleSource checks the selected page and collisions. DirectReader reads the source twice, converting once between reads. It compares fingerprints and rechecks the database settings through a fresh repository before sending bytes. A revoked page, a changed source or an unavailable file withholds the body.

Each read uses a distinct Stash namespace with the existing request cache and driver. File checks revalidate approved versions and guest access using a local Doctrine manager. The original namespace is restored even on exceptions. Callback writes through the scoped pool are temporary. Raw driver operations bypass the namespace. This is a freshness check within one request, without transactional guarantees after the final check.

DirectCatalog uses Concrete PageList on the default site, ordered by collection ID. Each request fetches at most 25 candidates and one lookahead row. It checks guest visibility and search exclusion, converts eligible content when Markdown is enabled and rechecks source fingerprints before returning links. It advances past withheld entries without publishing IDs in the response. A settings change aborts the batch. Work per candidate depends on content and dependencies. The catalogue shares the stored cursor codec and 64 KiB response bound, with no background scan, search endpoint or stored export requirement.

## Stored delivery

The operator profile keeps a derived representation in private storage.

1. The anonymous task builds a candidate list from the default site using Concrete’s sitemap rules or the configured pilot. It reads approved content in configured area order, checks guest permissions and calculates a source fingerprint.
2. Converters emit editorial HTML. The renderer produces Markdown with absolute links. The store verifies files and switches the active generation after staging it. A previous generation can remain available while a build runs.
3. Middleware handles explicit Markdown and index requests. It checks prepared bytes and compares current source fingerprints for individual exports. A mismatch withholds the export until regeneration. HTML follows the ordinary Concrete pipeline.
4. The index normally validates each entry. An optional revision-checked snapshot can reuse a previously verified link list. See [performance](performance.md) for the trust assumptions and fallback cost.

## Incremental document delivery

Dashboard enables the worker configuration and document reader together. Operators can [stage the reader switch](installation.md#switch-the-document-reader) separately. Incremental Markdown requests enter ExportStore. With incremental delivery enabled, ExportReader looks up a ready record by default site and path hash, verifies the live guest selection, page identity, approved version and fingerprint, and checks the SHA-256 digest of the private object. A second lookup rejects records changed during validation. An unavailable document stays unavailable until a valid record exists. Only the CLI writer creates object directories.

In incremental mode the default JSON route uses CatalogScan without requiring an operator prefix. It reads up to 25 candidates plus one lookahead row. It checks ready exports against the live guest source, then sends the selected IDs to a single independent CLI or PHP-FPM verifier per nonempty batch. Only matching results survive. The lookahead remains available to the next cursor. Changes to publishing settings abort the response.

Incremental delivery builds the complete text response on request from the same verified page records as the JSON list. It scans candidates in batches even when JSON is disabled. The text index consumes the lookahead row in each batch, so it verifies up to 50 entries with PHP-FPM or 26 with CLI. Each batch still requires a separate guest request. A failed verification service returns 503 without a partial list or fallback to an older full export. Separate requests can observe different queue states during an update.

## Optional alternate links

The optional HTML head hint uses the [alternate link relation](https://html.spec.whatwg.org/multipage/links.html#rel-alternate).

```html
<link rel="alternate" type="text/markdown" href="https://example.org/blog/example.md">
```

The `alternate` switch defaults to off. This hint can help software find a document. The document endpoint independently authorizes each request.

The middleware checks successful anonymous HTML GET requests on the canonical origin. It skips requests with query strings or authorization headers, full-page cache hits, existing Link or Age headers, encoded responses, duplicate hints and unsupported HTML structures. HTML must already have `no-store` or a compatible private, no-cache policy. Discovery preserves Cache-Control. Inserting a link changes the body, so the middleware removes Content-Length, ETag and Last-Modified.

- Direct delivery can reuse a successful conversion fingerprint. It still checks the current source, settings and guest access. See [direct discovery](discovery.md#direct-discovery).
- Scheduled delivery validates the stored export.
- Incremental delivery checks the private object and current source locally for the hint. Retrieving the document also requires independent guest verification.

Leave discovery off if a proxy might reuse HTML containing a withdrawn link. Test the final response at the public host.

## Optional incremental search and browsing

The [optional incremental catalogue](installation.md#optional-paginated-discovery) uses Concrete PageList and the native full-text index. It seeks forward by page ID in windows of 50 and examines at most 250 candidate rows per first pass. The default result limit is 25, the maximum is 50 and the encoded response is capped at 64 KiB. Search needs a verified extra result to issue a continuation. A match found beyond the budget can be missed. These limits do not bound database rows examined by full-text queries.

A nonempty candidate set requires an independent guest check. The default verifier starts a fixed Concrete CLI command and sends normalized filters, the starting position and up to 51 selected IDs over stdin. The optional [FPM verifier](installation.md#private-fpm-verifier) sends the same data with a fresh nonce and request MAC to a private socket. A fresh Concrete request runs the same selected-ID scan. The response must echo the nonce. The second pass repeats guest verification outside the first process's permission caches. Changed or missing entries are discarded. Each transport has a ten-second response budget. Empty results skip verification. This adds startup cost and requires deployment-specific concurrency controls. It does not provide a database transaction spanning HTTP transmission.

The incremental catalogue groups block ID lookups for pages with a single original Content or Image placement. Each pass counts all applicable placements, including those shared across versions. Multiple placements, nested areas, permission overrides and nonstandard controllers use Concrete’s normal enumeration. Concrete still loads the block in its page and area context and checks guest access to the area and block. Before accepting a window, the reader queries the placements it used again and rejects a changed mapping. The package does not populate Concrete’s block ID cache.

The incremental catalogue checks attribute assignments for each bounded group of page and version IDs. With the standard Concrete reader it can skip individual lookups for absent search exclusions and Editorial Markdown selections. Concrete still resolves assigned values, sitemap eligibility and access. A second query compares attribute value IDs before accepting the group. Each guest verification starts with a new set of assignments. No attribute values are inserted into Concrete caches by this optimization.

For FPM windows of up to 50 IDs, the verifier checks the most recent version IDs independently before and after scanning. If the latest version is approved, within its publication window and matches the export, Concrete loads ACTIVE directly. The version ID must match and PageList still checks guest permissions. Drafts, future versions and ambiguous cases use the normal PageList result loader. A change to the eligible version map during verification aborts the response.

The FPM verifier loads canonical paths independently for selected windows of up to 50 IDs. It checks the mapping again before returning results. Ambiguous paths still use Concrete lookups. CLI verification and individual document requests keep their ordinary reader. After area and block access checks, both scans may reuse a core Content or Image controller already attached to the exact block object in that request. Custom controllers use the normal lookup. No permission decisions cross requests.

Before broad release, validate both transports under representative PHP-FPM workloads, review rate limits and public query privacy, measure concurrent load and deep pagination on representative content, and test activation and rollback with real route owners. No production cutover is implied.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
