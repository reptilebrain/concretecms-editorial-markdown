![Editorial Markdown for Concrete CMS](docs/images/cover.png)

# Editorial Markdown for Concrete CMS

**Publish once. Serve humans HTML. Serve agents Markdown.**

[![PHP checks](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml/badge.svg)](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml)
[![License MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Editorial Markdown gives public Concrete CMS pages a Markdown version. A visitor can read `/blog/example` in HTML or request `/blog/example.md` on a site with Pretty URLs. Conversion runs locally without an AI service or API key. Concrete controls publication and guest access.

[Download Editorial Markdown 0.6.4](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.4) · [Install from the Dashboard ZIP](#install-from-the-dashboard-zip) · [Changelog](CHANGELOG.md)

**Upgrading to 0.6.4?** Replace the complete Dashboard bundle. For a private Composer installation, update `league/html-to-markdown` to 5.2.8 or later in the 5.x series. Review the selected areas and [refresh stored exports](docs/installation.md#upgrade-pause-and-remove). Pages whose output has changed may return 404 until refreshed.

## Choose what to publish

| Dashboard option | What visitors get |
| --- | --- |
| Markdown versions of your pages | The article text, headings, links and supported media metadata |
| Website content index | A text list of public page titles and links |
| Page list for apps (JSON) | A paginated list for software that reads your site |

Use any combination. If Markdown pages are off, the lists link to HTML. The package leaves your existing `llms.txt` alone. You can [select pages individually](docs/configuration.md#page-selection) or use Concrete’s sitemap rules.

Enable Markdown pages, the website content index and **Update changed pages only** to offer an experimental [section index](docs/configuration.md#experimental-tree-index). After a complete scan, open **Your links → Browse by section** as a guest. With Pretty URLs and the default index path, the address is `/llms-index.txt?tree=@`. Follow **Explore** to browse a section, even when its landing page has no article of its own. For example, a public Blog section can lead to guest-visible posts without creating an empty `/blog.md`.

Each group contains up to 50 candidates. Guest checks can shorten the list. Follow **Next pages** even if a group is empty. The regular `/llms-index.txt` still lists all eligible public pages. For larger sites, review [rate limiting for public lists](docs/configuration.md#rate-limiting-public-lists).

<details>
<summary>View publishing options in the Concrete CMS Dashboard</summary>

![Dashboard with Markdown and JSON selected, publishing paused and updates set to When requested](docs/images/dashboard.png)

</details>

## Which blocks work?

In Main, the package reads Content and Image blocks plus the standard views of FAQ, YouTube, File, Page List, Feature, Testimonial, Google Map and Horizontal Rule. It also converts simple static HTML and skips Search by default. New Dashboard installations keep readable content and mark the position of blocks without a converter. Choose **strict** to withhold the whole page instead. Existing installations retain strict behavior until you opt in. Both modes respect guest permissions. See [block handling](docs/configuration.md#unsupported-blocks) and [block adapters](docs/block-adapters.md).

### Using the Atomik theme

Version 0.6.4 recognizes [selected stock views](docs/configuration.md#unsupported-blocks) for Feature, Feature Link, Testimonial, Page List, Hero Image, Gallery and Image Slider. Modified templates need a separate converter. Guests must have access to every referenced file. Forms, boards and document libraries remain available through HTML.

If a resource card links to a page that returns 404 in Markdown, run [Diagnostics](docs/configuration.md#check-markdown-coverage). Review the text and choose **Publishing → Include Resource Content** if you want to publish it. This [optional setting](docs/configuration.md#review-resource-pages) applies to resource pages and leaves Resource Data unselected. Existing area profiles take precedence.

### Content blocks

Linked pictures require guest access to both the image and the target file. Embedded frames become a notice with any available title. Audio and video use a generic link label when the author supplied none. The converter never fetches external media.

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

See [Build a release](docs/development.md#build-a-release) to create the ZIP files. The installable code lives in `editorial_markdown/`. The `examples/` directory contains operator scripts. Use a full source checkout for the [release checks](docs/development.md) and [integration tests](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/tests/integration).
