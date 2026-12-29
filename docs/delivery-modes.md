# Choose an update method

Start with **When requested** for a first page. All three methods check current guest access.

| Update method | Choose it when | Preparation and delivery |
| --- | --- | --- |
| When requested | You have a file manager and no scheduler | Converts on each request and reads the source again to check stability. |
| On a schedule | You can run regular full exports | A scheduled task writes a private generation. Web PHP validates it at delivery. |
| Update changed pages only | You can maintain a queue and an independent guest verifier | A recurring worker processes changes and scans for missed updates. A separate guest process rechecks each document. |

Stored documents can become unavailable between approval and export. A working verifier cannot update a queue by itself. See [approval delays](troubleshooting.md#after-publication) and [operator commands](installation.md#run-and-verify).

Open **Content updates** to see which modes this host can run. Unavailable choices remain visible with a reason and a suggested fix. Reload the page after correcting the host configuration. These checks run in the administrator Dashboard. They do not start an export, create storage, change the selected mode or run on public traffic.

- All modes need a canonical site URL and readable converter dependencies.
- **When requested** works when web PHP cannot start processes and the host has no private pool.
- **On a schedule** also needs Pretty URLs and private writable storage. If no directory is configured, Dashboard checks whether it can create one beside the web root. The host can run an external CLI scheduler even if the web process cannot start PHP CLI. Confirm that schedule separately.
- **Update changed pages only** adds a live guest verification requirement. Dashboard checks the CLI process functions and executable before probing CLI. It probes PHP-FPM only when a private pool has been configured. A working verifier does not prove that the incremental worker is scheduled.

If the saved verifier fails, Dashboard flags the installation and keeps the saved selection visible. Restore that verifier, explicitly select a verified replacement, or pause delivery by clearing **Publish the selected formats** and saving. The server rechecks the requested mode and verifier when enabling delivery.

Choose **Content updates → Update method** and save. This applies to site-wide profiles. Legacy single-article profiles keep their current mode. On demand needs no server changes. The other modes require Pretty URLs, writable private storage and scheduled tasks. Switching profiles can invalidate exports immediately. Plan the switch during a maintenance window, keep the old profile and storage for rollback, and verify as a signed-out guest.

For incremental delivery, provision the [worker](installation.md#incremental-queue) first. Schedule the incremental task. After saving, run the worker until one complete scan has finished with no queued or failed jobs. Check the selected documents and lists as a guest. They share the same queue and need no separate build.

**Visitor access checks** applies only to incremental delivery. PHP CLI is the default unless the operator has configured a [dedicated PHP-FPM verifier](installation.md#private-fpm-verifier). Update the private script together with the package. The host controls the pool, socket, script and key. Saving tests the requested backend against the current site and package before committing the selection. Failure leaves the previous selection in place. If the pool goes down later, documents are withheld. Select a working verifier explicitly or pause delivery. Neither static nor on-demand pool management can be changed here.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
