![Editorial Markdown for Concrete CMS](docs/images/cover.png)

# Editorial Markdown for Concrete CMS

**Publish once. Serve humans HTML. Serve agents Markdown.**

[![PHP checks](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml/badge.svg)](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml)
[![License MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Editorial Markdown gives public Concrete CMS pages a Markdown version. A visitor can read `/blog/example` in HTML or request `/blog/example.md` on a site with Pretty URLs. Conversion runs locally without an AI service or API key. Concrete controls publication and guest access.

**Version 0.6.4** adds support for reviewed Atomik templates and keeps public sections navigable when a parent has no article. Resource Content is opt-in. Review selected areas and refresh stored exports after upgrading. See [configuration](docs/configuration.md).

Version 0.6.3 resolves local `view_inline` links using the approved file version. A linked picture requires guest access to both the picture and the link target.

Version 0.6.2 preserves formatted telephone links and adds support for simple tables and common formatting in [static HTML blocks](docs/configuration.md). Section browsing keeps the complete index link on the first root response. See [rate limiting public lists](docs/configuration.md#rate-limiting-public-lists) for large sites.

Version 0.6.1 fixed images inserted in Content blocks, separated figure captions from images and removed editor formatting from inline code.

Version 0.6.0 introduced experimental [section browsing](docs/configuration.md#experimental-tree-index) for incremental exports. Follow breadcrumbs and links to the next group of pages, or use the complete text index. Dashboard now shows the progress of a block review and lets you pause and resume it. To build the Dashboard ZIP from source, see the [build instructions](docs/development.md#build-a-release). For an existing installation, start with [upgrading safely](docs/installation.md#upgrade-pause-and-remove).

## Choose what to publish

| Dashboard option | What visitors get |
| --- | --- |
| Markdown versions of your pages | The article text, headings, links and supported media metadata |
| Website content index | A text list of public page titles and links |
| Page list for apps (JSON) | A paginated list for software that reads your site |

Use any combination. If Markdown pages are off, the lists link to HTML. The package leaves your existing `llms.txt` alone. You can [select pages individually](docs/configuration.md#page-selection) or use Concrete’s sitemap rules.

<details>
<summary>View publishing options in the Concrete CMS Dashboard</summary>

![Dashboard with Markdown and JSON selected, publishing paused and updates set to When requested](docs/images/dashboard.png)

</details>

## Which blocks work?

In Main, the package reads Content and Image blocks plus the standard views of FAQ, YouTube, File, Page List, Feature, Testimonial, Google Map and Horizontal Rule. It also converts simple static HTML and skips Search by default. New Dashboard installations keep readable content and mark the position of blocks without a converter. Choose **strict** to withhold the whole page instead. Existing installations retain strict behavior until you opt in. Both modes respect guest permissions. See [block handling](docs/configuration.md#unsupported-blocks) and [block adapters](docs/block-adapters.md).

Inside a Content block, embedded frames become a notice with any available title. Audio and video use a generic link label when the author supplied none. The converter never fetches external media.

## Install from the Dashboard ZIP

Use Concrete CMS 9.5.5 or later and PHP 8.2–8.x with DOM, XML and mbstring. The default site needs a canonical URL at the domain root. The [compatibility matrix](docs/release-readiness.md#required-version-matrix) covers Concrete 9.5.5–9.5.8. PHP Sodium is required for the on-demand lists.

1. Verify **`editorial_markdown-0.6.4-dashboard.zip`** against `SHA256SUMS`. GitHub’s automatic source archives lack the bundled converter.
2. Use your hosting file manager to extract the ZIP into Concrete’s `packages/` folder. Check for `packages/editorial_markdown/controller.php`.
3. As superuser, open **Dashboard → Extend Concrete → Add Functionality** and install **Editorial Markdown**. Publishing starts off.
4. Under **System & Settings → Automation → Editorial Markdown**, select the formats you want. Leave **Update method** on **When requested**, turn on **Publish the selected formats** and save.
5. Copy an address from **Your links** into a private window. Test a published page with supported content in the Main area. Check the [address examples](docs/configuration.md#direct-discovery) if you see HTML or a 404.

On-demand delivery needs no SSH, Composer on the host or scheduled job. With Pretty URLs disabled, the host must pass the path after `index.php` to Concrete. Keep export addresses out of shared caches.

## Other installation options

- [Operator ZIP](docs/installation.md#release-bundles) includes dependencies for private deployment. Use it for scheduled builds or incremental exports. [Compare update methods](docs/configuration.md#choosing-a-delivery-mode) before switching.
- [Developer ZIP and private Composer installation](docs/installation.md#private-composer-distribution) support custom deployments. Composer installs the library. You still register the package in Concrete.

## Live examples

Compare each article with the Markdown generated from the same Concrete CMS page. If you’re signed in to either site, open its Markdown link in a private window.

| Site | Article | HTML | Markdown |
| --- | --- | --- | --- |
| HardHQ | Hello World | [View HTML](https://www.hardhq.com/blog/hello-world) | [View Markdown](https://www.hardhq.com/blog/hello-world.md) |
| Nordic Forest Echoes | Familiar Places, New Perspectives | [View HTML](https://www.nordicforestechoes.com/blog/familiar-places-new-perspectives) | [View Markdown](https://www.nordicforestechoes.com/blog/familiar-places-new-perspectives.md) |

### Example output

The HardHQ article starts like this.

```markdown
# Hello World

[Original article](<https://www.hardhq.com/blog/hello-world>)

Language: en-US · Published: 2026-09-12

By Per
```

## Guides

[Installation](docs/installation.md) · [Configuration](docs/configuration.md) · [Architecture](docs/architecture.md) · [Security](SECURITY.md) · [Performance](docs/performance.md) · [Block adapters](docs/block-adapters.md) · [Troubleshooting](docs/troubleshooting.md)

[Development](docs/development.md) · [Release readiness](docs/release-readiness.md) · [Changelog](CHANGELOG.md)

## Working on the package

The installable code lives in `editorial_markdown/`. The `examples/` directory contains operator scripts. Use a full source checkout for the [release checks](docs/development.md) and [integration tests](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/tests/integration).
