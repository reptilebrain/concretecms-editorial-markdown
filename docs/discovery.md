# Discovery, indexes and caches

Concrete uses sitemap eligibility and [page selections](dashboard.md#page-selection) to decide which pages to consider. It queries the CMS directly. Regenerating sitemap XML cannot grant access. A listing or hint is a way to find an address. Each request still needs a published, eligible source and current guest access.

```text
/llms.txt (existing file or optional generated response)
  ├─ /llms-index.txt             → document links
  └─ /llms-index.txt?tree=@      → Explore → Read page
/markdown/pages (optional JSON) → HTML and optional Markdown links
HTML alternate link             → direct .md request
```

For example, a reader looking for lenses can follow the section link in `/llms.txt`, choose **Explore** under Products, then Cameras, and open `/products/cameras/lenses.md`. A client that already knows this address can request it directly. With Markdown pages disabled, lists link to HTML. Discovery cannot guarantee crawling, indexing, traffic or AI citations.

## Which list should I use?

| Goal | Start here |
| --- | --- |
| Read one known article | Request its `.md` address directly. |
| Find a topic within a large site | Follow **Explore** from the experimental incremental section root. |
| Enumerate the site | Use the complete stored text index or follow every **Next pages** link on demand. |
| Import records into an app | Enable **Page list for apps (JSON)** and follow its continuation links. |

Scheduled profiles keep their chosen text path. Selecting JSON on a scheduled profile enables the front controller list. Incremental profiles can use [operator-configured discovery routes](installation.md#optional-paginated-discovery). Save and regenerate stored exports after changing formats.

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

## Experimental tree index

With incremental delivery, guest Markdown pages and the text index enabled, try
`/llms-index.txt?tree=@` on a test site. This requires Pretty URLs, the default
index path, a canonical site URL, a catalogue key and PHP Sodium.
Starting with 0.6.6, clients that encode the root as `tree=%40` can use the same
index and pagination links. An empty `tree=` remains invalid. The regular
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

## Check a public response

On a test site, use a private window with no CMS session. In the Network panel inspect the response body and headers. Disabling the browser cache alone does not bypass a CDN.

1. With **Help apps find Markdown from your web pages** enabled, request a freshly rendered eligible HTML page such as `/example`. Look in the source for the alternate link and check the cache policy above.
2. Repeat with a confirmed Concrete full-page cache hit. The original HTML can lack the link. A CDN hit may also return HTML without contacting Concrete. Compare a host-approved origin request using the same canonical host and path with the public response.
3. Request `/example.md` independently. Expect 200, `text/markdown` and `no-store`. Keep the full query string when proxying lists, continuations and front controller URLs. Bypass shared storage for all export routes, including error responses.
4. On that test page revoke guest access. Verify an empty 404 for the document at both layers before regenerating stored files. Check that the index no longer links to it. Restore access and refresh exports if needed. If a proxy serves old content, pause delivery and correct its rules before resuming.

For incremental delivery, the complete index validates the entire collection on each request. Scheduled exports use their private generation. A site may configure a different text path or a private discovery prefix. Use the saved addresses and [budget for public list traffic](configuration.md#rate-limiting-public-lists).

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
