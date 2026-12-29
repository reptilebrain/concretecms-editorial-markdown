# Frequently asked questions

**Do I need AI credentials?** No. PHP converts the selected content locally. No external AI service or API key is involved. [See how conversion works](architecture.md).

**What becomes public?** You choose Markdown pages, a text index and a JSON list independently. A guest must be able to read the published source. Private pages stay private. Review public author and image metadata too. [Choose formats](dashboard.md#choosing-what-to-publish).

**Can I leave a public page out?** Set **Markdown export** to **Exclude** in the page properties and publish the change. The HTML page remains available. [Page selection](dashboard.md#page-selection).

**What happens to unsupported blocks?** Tolerant mode can keep readable text with a notice. Strict mode withholds the page. A failed permission check still prevents delivery. [Check supported blocks](supported-blocks.md).

**Will shared hosting work?** For **When requested**, the Dashboard ZIP needs file access and a superuser account. You can install without SSH or Composer. Without Pretty URLs your host needs PATH_INFO. [Try a first page](getting-started.md).

**Will my existing llms.txt change?** No. Add the suggested link manually if you want it. Discovery helps clients find documents. It cannot guarantee crawling, indexing, traffic or AI citations. [Browse the discovery routes](discovery.md).

**Can I keep Concrete’s full-page cache and Cloudflare?** Cached HTML can lack the alternate link. Keep Markdown and list requests out of shared caches, including query routes. [Check the origin and CDN](discovery.md#check-a-public-response).

**How do I stop publishing?** Clear **Publish the selected formats** and save. Uninstall also removes database settings, the selection attribute, saved choices and queue state. Private exports and separately managed dependencies remain on disk. [Read the removal checklist](upgrading.md#pause-or-uninstall) before reinstalling.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
