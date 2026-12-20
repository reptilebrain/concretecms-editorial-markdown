# Security policy

Report issues affecting the latest release or main privately. If the repository's Security tab offers **Report a vulnerability**, use it. Otherwise use the [HardHQ contact form](https://www.hardhq.com/contact) to request a private follow-up. Send only a brief description and a contact address there. Keep sensitive details out of public issues, discussions and logs.

Include the package commit, Concrete, PHP and database versions, affected delivery mode, expected behavior, observed status and a minimal reproduction using synthetic content. Never include credentials, cookies, database dumps or private exports. Fixes target main and the next release. Older branches have no guaranteed backport policy.

## Deployment boundaries

- For direct delivery, require anonymous access checks on every request. Verify the proxy respects query strings and no-store. Never share cached responses for front controller queries.
- For stored delivery, run generation as an anonymous CLI process. Restrict writes to the private export store to trusted processes. Treat configuration, converters, dependency files and snapshots as trusted code or data. Keep them outside the public directory.
- Route Markdown and the index through Concrete. Disable reverse proxy and CDN caching for those paths and preserve `no-store`. Direct file serving would bypass the checks.
- Review every area, adapter and metadata mapping for guest visibility. Do not rely on an exclusion attribute to protect the underlying HTML. Restrict access in Concrete itself.
- Leave snapshots off for unreviewed integrations. See [performance and limitations](docs/performance.md). Test withdrawal through the public proxy after every integration change.
- If disclosure is suspected, disable delivery, stop the warmer, check origin and edge behavior, and preserve relevant logs privately. Review generated files and access rules before restoring service.

Automated tests cover selected cases. They do not constitute an independent security audit.
