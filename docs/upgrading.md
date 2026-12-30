# Upgrading and removing Editorial Markdown

Read the [version notes](#version-notes) first, especially when enabling new converters on existing public pages.

**Before deployment**, review the [converter advisory](compatibility.md#converter-advisory).

## Upgrade an existing site

1. Record your publishing choices and guest URLs. Stop scheduled jobs and workers. Back up the package, configuration, database and private exports together.
2. Keep the installation layout you already use. Replace the package directory with the matching bundle verified against the release SHA256SUMS. For an operator installation, update the private dependencies and any dedicated verifier script too.
3. Use Concrete’s package update when offered, or run `php concrete/bin/concrete c5:package:update editorial_markdown` from the web root. An update preserves settings and page selections. Avoid uninstalling to upgrade.
4. Clear Concrete’s cache, reopen Dashboard and verify the saved mode. In direct mode, test the links immediately. For stored profiles, resume the [scheduled full export](installation.md#run-and-verify) or [incremental worker](installation.md#incremental-queue) and verify regeneration.
5. Check published and excluded pages while signed out. Confirm that shared caches respect the export policy. For rollback, restore the matching backup together and account for edits made since the backup.

## Security update from 0.6.4 to 0.6.5

The published 0.6.5 bundles include 5.2.10, which only partially addresses the advisory. The source update requires 5.2.11 or later in the 5.x series. Check the actual converter version before deploying.

Replace the entire runtime along with the package. Verify the bundled converter or run `composer show --locked league/html-to-markdown` and `composer audit --locked` in your private consumer. Ensure PHP workers see the replacement files. Refresh all stored exports, including scheduled snapshots. An unchanged document from a recognized 0.6.4 bundle can remain readable if current guest checks and a fresh conversion agree with the stored export. A document whose code or link text changes can return 404 and leave the index until regenerated. Recheck both the document and its listing after the refresh.

## Version notes

Upgrade the converter alongside the package. Replace the entire Dashboard bundle or deploy the new private dependencies and lock together. For private Composer installations, check the [converter version and advisory](compatibility.md#converter-advisory) before deploying the lock file. Review previously omitted Atomik blocks in selected areas before enabling the release. Resource Content remains off by default.

When moving from 0.5.2 or 0.6.0–0.6.3 to 0.6.4, resume the scheduled export or incremental worker after the package update. An unchanged export can remain available while the worker catches up. The reader checks guest access, reconstructs the previous fingerprint with current content and settings, and requires a fresh conversion to match the stored bytes. The 0.6.3 bridge recognizes the released Dashboard and operator dependency hashes. A custom lock change can require regeneration of every document. Changed or unverifiable exports stay unavailable until refreshed. For incremental delivery, allow a full scan and drain the queue. For scheduled delivery, run a full export. Check a public document and its index as a guest before and after the refresh.

From 0.5.1 onward the incremental worker supplies documents and both lists. When upgrading from 0.5.0, resume that worker after the update. Verify both lists and an updated page as a guest before retiring any separate full export job used only for the text index. Scheduled full exports still need their own job.

When upgrading from a version before 0.5.0, review the [new block support](supported-blocks.md#unsupported-blocks). Existing configurations without a saved block policy remain strict, but pages previously withheld because of unsupported blocks may now qualify. Pause publishing if you need to review those pages first. Refresh background exports and the text index before resuming.

## Pause or uninstall

To pause all formats, clear **Publish the selected formats** and save. This preserves your choices. Private configurations can set `editorial_markdown::pilot.enabled` to false.

**Before uninstalling**, record any explicit **Include** and **Exclude** selections. Uninstallation removes queue state, including pending and failed jobs. It also removes the package's database settings, its Markdown selection attribute and the saved page choices. After reinstalling, restore those choices before enabling exports. In site-wide mode, previously excluded public pages can otherwise appear in Markdown and the index again if they qualify for the sitemap.

Concrete 9.5.5 and 9.5.7 build a deletion query in `DatabaseLoader::clearNamespace()` without executing it. After the native uninstall, the package removes any remaining rows matching its exact namespace and the `pilot` and `delivery` groups. It leaves operator-managed private exports and dependencies on disk. Verify the export addresses are closed before removing private export files. The current implementation uses explicit addresses and controlled delivery. Content negotiation and direct delivery from the web server are outside this version.

Run `php concrete/bin/concrete c5:package:uninstall editorial_markdown` only after recording the selections. Stop scheduled tasks first.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
