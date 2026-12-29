# Publishing from the Dashboard

Open **Dashboard → System & Settings → Automation → Editorial Markdown** as the Concrete superuser. Delivery starts disabled. New [Dashboard ZIP](installation.md#dashboard-installation) installations convert the Main area on demand. Page title and form blocks are skipped. Check the canonical origin before enabling delivery. Use the front controller link shown on the settings page for sites without Pretty URLs.

![Publishing controls in the Concrete Dashboard](images/dashboard.png)

## Reading the Dashboard

- **Overview** shows the saved choices and server checks. A selected format may still need a successful export.
- **Publishing** lets you pause all formats or choose any combination. Save with all three formats unchecked to stop publication.
- **Content updates** controls when the selected formats are prepared.
- **Server information** reports available visitor access checks. The heading changes to **Advanced settings** when you can choose a verifier or adjust saved index checks.
- **Your links** shows the configured addresses. Test them in a private window. The home page needs supported public content. Copy the optional entry to an existing `llms.txt` yourself.
- **Diagnostics** contains checks, export history, rebuild controls and pending updates where applicable.

## Choosing what to publish

| Markdown pages | Website content index | What visitors get |
| --- | --- | --- |
| On | On | Markdown pages and a text list linking to them |
| On | Off | Markdown pages without a text list |
| Off | On | A text list linking to original HTML pages |
| Off | Off | Only the optional JSON list, if selected |

**Page list for apps (JSON)** works independently. Each result includes a title and an HTML URL. With Markdown pages enabled, it also includes a `markdown` URL. Turning off pages disables automatic HTML discovery and skips Markdown conversion for the lists. Guest checks, content eligibility and file checks still apply. The private export can contain metadata for validation. No public metadata object is served as a document.

Check **Publish the selected formats** and click **Save settings**. Reopen the page to confirm the saved choices. Clear that checkbox and save to pause. For background updates, [choose a delivery method](delivery-modes.md) with your operator before switching.

Use [discovery and cache checks](discovery.md) to test the links as a guest. Review [supported blocks and omission policy](supported-blocks.md) before enabling an unfamiliar layout.

## Page selection

The **Markdown export** attribute is available in Concrete's page attributes. **Automatic** is the default when no value is set. It follows Concrete's sitemap eligibility rules in site-wide mode. **Include** can select a guest-readable published page outside the sitemap rules. **Exclude** withholds the page from Markdown delivery and the index as soon as the change is published. The attribute applies only to Markdown. Guest permissions and publication checks still apply to every export. For configurations that retain the original pilot page, selecting **Automatic** explicitly returns that page to the native sitemap rules.

Choose the value in the individual page's properties and publish the change. The Dashboard screenshot shows the installed attribute definition for reference. Leave its global options in place.

<details>
<summary>View the page attribute definition in Concrete 9.5.7</summary>

Earlier releases used Swedish labels. Upgrading keeps the existing option IDs and page choices. Concrete translates the English option values through its SelectAttributeValue context.

![Legacy Markdown-export attribute with Automatisk, Inkludera and Exkludera options](images/options.png)

</details>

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

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
