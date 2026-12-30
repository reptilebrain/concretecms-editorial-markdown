# Compatibility and test coverage

For 0.6.5, the most directly tested starting point is Concrete CMS 9.5.8 with PHP 8.4.27. Check your host against Concrete’s own requirements too.

| Evidence | Coverage | What it establishes |
| --- | --- | --- |
| [Package controller](../editorial_markdown/controller.php) and [Composer library](../composer.json) | Concrete CMS ≥9.5.5, PHP ^8.2 (8.2 through 8.x), DOM and mbstring | Declared minimums. Provide XML support for the converter. A later CMS or PHP release still needs testing. |
| [Pull request checks](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/v0.6.5/.github/workflows/php.yml) | PHP 8.2 and 8.4 | PHP syntax and editorial output regressions. PHP 8.4 also runs style, dependency audit and ZIP, Composer and index integration checks. |
| [0.6.5 compatibility receipt](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/v0.6.5/tests/compatibility.txt) | Concrete 9.5.5, 9.5.6, 9.5.7 and 9.5.8, each on PHP 8.4.27 | Four clean integration profiles, 23 passes per profile and four output checks, including upgrade coverage from 0.6.4. |
| [Additional checks](release-readiness.md) | Concrete 9.5.8 | The 0.6.5 Dashboard upgrade was checked separately. The Atomik Full results below the 0.6.4 heading are historical. These checks do not establish the same coverage on every minor release. |

The pinned 9.5.6 distribution reports **9.5.5** internally. The receipt identifies it by Composer reference `68e0ace9665a94d3b321fcbdc7db6cb4f3943570`. Verify that reference before counting the profile.

## Host requirements by task

- All methods need a canonical origin for the default site at the domain root and a readable converter. The Dashboard ZIP bundles it.
- Individual on-demand pages can use PATH_INFO without Pretty URLs. On-demand lists need PHP Sodium and a cursor key initialized by saving. See [addresses](discovery.md#direct-discovery).
- Stored methods require Pretty URLs, shared writable private storage outside the web root and a scheduler. Incremental delivery also needs an independent guest verifier via PHP CLI or a dedicated PHP-FPM pool. Section browsing needs Sodium, a catalogue key and the default index path. See [delivery modes](delivery-modes.md).
- The [current Composer manifest](../composer.json) requires `league/html-to-markdown` `^5.2.11`. The 0.6.4 manifest allowed `^5.2.8`.

## Converter advisory

The [0.6.5 release](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.5) bundles `league/html-to-markdown` 5.2.10 in the Dashboard and operator ZIPs. The developer ZIP requires a separate Composer install.

The [upstream advisory](https://github.com/thephpleague/html-to-markdown/security/advisories/GHSA-pgg8-xfc5-wqqr) covers versions through 5.2.10, including the converters bundled with 0.6.4 and 0.6.5. Some Markdown renderers can interpret code or link text as active content. See the [5.2.11 fixes](https://github.com/thephpleague/html-to-markdown/blob/5.2.11/CHANGELOG.md). Sanitize HTML after rendering Markdown and review custom converters.

[Upgrade the package and its runtime together](upgrading.md#security-update-from-064-to-065), then refresh stored exports. For a private Composer installation, run `composer show --locked league/html-to-markdown` and `composer audit --locked` in the consumer directory.

## Refreshing this matrix

For each release compare the controller, Composer constraints, locked converter, workflow and [release evidence](release-readiness.md) at the same candidate revision. Run the [required matrix](development.md#required-compatibility-matrix), verify core references and reported versions, then update the receipt and this table together. List additional experiments separately. A green PR alone cannot extend the integration range.

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
