![Editorial Markdown for Concrete CMS](docs/images/cover.png)

# Editorial Markdown for Concrete CMS

**Publish once. Serve humans HTML. Serve agents Markdown.**

[![PHP checks](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml/badge.svg)](https://github.com/reptilebrain/concretecms-editorial-markdown/actions/workflows/php.yml)
[![License MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Editorial Markdown gives public Concrete CMS pages a Markdown version. A visitor can read `/blog/example` in HTML or request `/blog/example.md` on a site with Pretty URLs. Conversion runs locally without an AI service or API key. Concrete controls publication and guest access.

Choose the pages and content areas to publish. The package checks what a signed-out visitor can read before serving the document.

## Live examples

Compare each article with the Markdown generated from the same Concrete CMS page. If you’re signed in to either site, open its Markdown link in a private window.

| Site | Article | HTML | Markdown |
| --- | --- | --- | --- |
| HardHQ | Hello World | [View HTML](https://www.hardhq.com/blog/hello-world) | [View Markdown](https://www.hardhq.com/blog/hello-world.md) |
| Nordic Forest Echoes | Familiar Places, New Perspectives | [View HTML](https://www.nordicforestechoes.com/blog/familiar-places-new-perspectives) | [View Markdown](https://www.nordicforestechoes.com/blog/familiar-places-new-perspectives.md) |

## Install from the Dashboard ZIP

Use Concrete CMS 9.5.5 or later on PHP 8.2–8.x with DOM, XML and mbstring. Use the default site at the root of its own domain. Check [tested versions and optional requirements](docs/compatibility.md).

Start on a test site. **The published 0.6.5 bundles contain a converter affected by a security advisory.** The source update requires 5.2.11 or later in the 5.x series. Review the [converter advisory](docs/compatibility.md#converter-advisory).

**Already installed?** Follow the [upgrade and rollback guide](docs/upgrading.md) before replacing any files.

1. Download `editorial_markdown-0.6.5-dashboard.zip` and `SHA256SUMS` from [release 0.6.5](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.5). Verify the ZIP and extract it once into `packages/`.
2. As superuser, open **Dashboard → Extend Concrete → Add Functionality** and install **Editorial Markdown**.
3. In **System & Settings → Automation → Editorial Markdown**, select **Markdown versions of your pages**, **When requested (recommended)** and **Publish the selected formats**. Click **Save settings**.
4. Open a published page with a Content block in Main in a private window. With Pretty URLs on, try `/example.md` for `/example`.

[Getting started without a shell](docs/getting-started.md) covers verification, Pretty URLs off and a reversible access check. [Troubleshooting](docs/troubleshooting.md) covers unexpected responses.

## Choose what to publish

| Dashboard option | What visitors get |
| --- | --- |
| Markdown versions of your pages | The article text, headings, links and supported media metadata |
| Website content index | A text list of public page titles and links |
| Page list for apps (JSON) | A paginated list for software that reads your site |

Use any combination. If Markdown pages are off, the lists link to HTML. The package leaves your existing `llms.txt` alone. You can [select pages individually](docs/dashboard.md#page-selection) or use Concrete’s sitemap rules.

See [Dashboard settings](docs/dashboard.md) and [discovery, section browsing and caches](docs/discovery.md).

## Which blocks work?

Start with Content and Image in Main. A standard view and a custom template can produce different results.

For Atomik, check the [reviewed templates](docs/supported-blocks.md#atomik-templates) and [Resource page selection](docs/dashboard.md#review-resource-pages). See [linked images and embedded media](docs/supported-blocks.md#content-blocks).

## Other installation options

- [Operator ZIP](docs/installation.md#release-bundles) includes dependencies for private deployment. Use it for scheduled builds or incremental exports. [Compare update methods](docs/delivery-modes.md) before switching.
- [Developer ZIP and private Composer installation](docs/installation.md#private-composer-distribution) support custom deployments. Composer installs the library. You still register the package in Concrete.

## Guides

[Documentation by task](docs/) · [FAQ](docs/faq.md) · [Development](docs/development.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
