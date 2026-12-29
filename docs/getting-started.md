# Getting started with the Dashboard ZIP

You need a hosting file manager and a Concrete superuser account. Start on a test site. This choice can publish **all eligible pages**. Review existing content and exclusions first. For an existing installation use [Upgrading](upgrading.md).

**Before deployment**, review the [converter advisory](compatibility.md#converter-advisory). Use the 0.6.4 bundle on an isolated test site for this walkthrough.

## Install once

1. Check the [requirements](compatibility.md). Under **Sites & Domains**, confirm that the default site has a canonical URL such as `https://example.org` with no subdirectory.
2. Download [the 0.6.4 Dashboard ZIP and SHA256SUMS](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.4). GitHub’s automatic **Source code** archives lack the bundled converter. The developer ZIP also needs separate dependencies.
3. On your computer open a checksum utility, choose **SHA-256** and select `editorial_markdown-0.6.4-dashboard.zip`. Match all 64 hexadecimal characters to the line ending with that filename in `SHA256SUMS`. Stop if they differ.
4. In your file manager, extract the ZIP once into Concrete’s `packages/` directory. Check for `packages/editorial_markdown/controller.php`. If there is a second enclosing folder, move the inner package into place. Keep the ZIP outside the public directory.
5. Sign in as superuser. Go to **Dashboard → Extend Concrete → Add Functionality**. Click **Install** beside **Editorial Markdown**. Publishing starts off.

## Publish one example

Create a guest-readable page named **Example** at `/example`. Put a **Content** block containing “Dashboard sample.” in **Main**. Publish the page, leave **Markdown export** on **Automatic** and check that the page qualifies for the sitemap.

Open **Dashboard → System & Settings → Automation → Editorial Markdown**.

1. Under **Publishing**, select **Markdown versions of your pages**. Clear **Website content index**, **Page list for apps (JSON)** and **Help apps find Markdown from your web pages** for this walkthrough. Leave **Include Resource Content** on **Use selected areas only** if shown.
2. Under **Content updates → Update method**, select **When requested (recommended)**. No scheduled job, private export store, SSH or server-side Composer installation is needed.
3. Check **Publish the selected formats** and click **Save settings**. Check **Overview** and **Diagnostics → Installation checks**. The lists and HTML discovery stay off.

## Test as a guest

Use **Your links** to check the domain and address style. The home link tests the home page, which needs its own readable content. For this example open the matching address in a private window without a Dashboard session.

| Pretty URLs | HTML | Markdown |
| --- | --- | --- |
| On | `/example` | `/example.md` |
| Off | `/index.php/example` | `/index.php/editorial-markdown?editorial_markdown=example.md` |

With Pretty URLs off, the server must pass the path after `index.php` to Concrete as PATH_INFO. Expect a text document or download with a heading, original link, metadata and the sentence. For example, with Pretty URLs on the opening lines are

```markdown
# Example

[Original article](<https://example.org/example>)
```

Check for HTTP 200, `text/markdown` and `Cache-Control` containing `no-store` in the browser’s Network panel. For an HTML response or 404 use [Troubleshooting](troubleshooting.md#missing-document).

## Check exclusion and undo it

In the signed-in window, open the example page’s properties, select **Markdown export → Exclude** and publish the change. Reload both addresses privately. HTML should still work and the Markdown request should return 404. Restore **Automatic**, publish and verify that the text returns. If excluded text remains available, pause publication and check [shared caches](discovery.md#check-a-public-response).

To pause, clear **Publish the selected formats** and save. The selections stay in place. A disabled query URL can return ordinary HTML. See [Dashboard](dashboard.md) to choose more formats.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
