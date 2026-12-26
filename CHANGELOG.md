# Changelog

This project follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## Unreleased

## 0.6.0 - Release candidate

### Added

- Browse incremental exports by section with breadcrumbs, short descriptions and continuation links for groups of 50 candidates. A complete index remains available.
- Optionally publish links to both indexes at an unused `/llms.txt` address.
- Track and pause the Dashboard review of pages with unsupported blocks.

### Changed

- Group page, attribute and block lookups within each guest verification pass. Limit eligible numbered Page List queries to the first visible page of results.
- Recheck unchanged 0.5.2 exports during the transition to the new fingerprint format.

## 0.5.2 - 2026-12-24

### Changed

- Batch path lookups and reuse attribute and permission definitions within each verification pass for on-demand lists. Guest permissions are still checked for each page.
- Preload the standard guest group hierarchy only for on-demand lists. Leave existing request cache entries untouched.

### Fixed

- Recheck page selections before returning on-demand documents and lists so a changed attribute value can take effect even when the page version stays the same.

## 0.5.1 - 2026-12-23

### Security

- Require `league/html-to-markdown` 5.2.7 or a newer compatible release. The bundled converter is updated to 5.2.7.

### Changed

- Optional index snapshots now skip database hashing when any included table exceeds the digest capacity. The index falls back to live validation.
- The default incremental JSON page list now groups guest checks in one independent verification request per nonempty batch. No custom URL prefix is required.

### Fixed

- Incremental delivery now serves the text index, JSON list and documents from the same verified page records. The incremental worker is the only scheduled job required in this mode.

## 0.5.0 - 2026-12-23

### Added

- Convert simple static HTML blocks and report unsupported markup in Dashboard. Skip Search by default while retaining guest permission checks and explicit converters.
- Convert standard FAQ, YouTube, File, Page List, Feature, Testimonial, Google Map and Horizontal Rule blocks without site configuration. Review previously withheld pages before upgrading.
- Choose tolerant or strict handling of unmapped blocks in Dashboard. New configurations keep readable sections with omission notices. Existing configurations retain strict behavior.
- Review unsupported blocks in Dashboard and check affected Markdown documents as a guest.

### Fixed

- Treat strict-mode exclusions as ineligible pages so workers avoid retrying them as conversion failures.

## 0.4.3 - 2026-12-22

### Fixed

- Respect existing Concrete routes before applying direct Markdown request restrictions.
- Preserve telephone links and separate definition list entries. Mark embedded frames and handle missing audio and video labels.
- Use English page selection options and migrate legacy labels without changing saved choices.

## 0.4.2 - 2026-12-20

### Added

- Include the Editorial Markdown icon in all three distribution archives.

### Changed

- Pin Composer to 2.11.4 for release builds.

## 0.4.1 - 2026-12-20

### Fixed

- Allow Markdown discovery on freshly rendered, eligible responses when site-wide full-page caching is enabled. Explain full-page cache hits in Dashboard. Cached copies remain free of package-generated links.

## 0.4.0 - 2026-12-20

### Changed

- Require Concrete CMS 9.5.5 or later. Back up the database, package and private exports before upgrading. Keep existing scheduled tasks for stored profiles.
- Publish Markdown pages, the text index and the JSON list independently. Lists link to HTML when Markdown is disabled.
- Show Server information when the Dashboard has no editable advanced controls.
- Optional HTML discovery now preserves cache policy and reuses successful direct conversion fingerprints while checking permissions on every eligible request.
- The Dashboard groups delivery status, guest links, settings and diagnostics. Copy buttons support manual selection when clipboard access is unavailable.

### Added

- Dashboard detects local delivery requirements, explains disabled choices and checks configured guest verifiers without changing active settings.
- Dashboard delivery mode selection, verified CLI or private PHP-FPM selection for incremental documents, a JSON catalogue switch and runtime diagnostics.
- Automatic paginated JSON catalogue for direct delivery, HTTP discovery links, a copyable llms.txt entry and optional verified HTML alternate links.
- Direct generation for fresh Dashboard ZIP installations with a bundled converter and front controller links. Existing stored profiles retain the scheduled export workflow.
- Opt-in paginated JSON browsing and title-confirmed search using Concrete PageList with guest revalidation.
- Package-managed incremental queue tables, Dashboard diagnostics and retry controls, optional event capture, a bounded CLI worker and independently selectable guest-validated per-page delivery.
- Superuser Dashboard settings, installation checks, private export reports and a rebuild queue for scheduled CLI tasks.
- Dashboard suggestions for occupied index paths and a Markdown link to copy into an existing `/llms.txt`.
- Operator and developer bundles, checksums, private Composer installation tests and release draft automation.
- Explicit public author page types, Atomik byline recognition and PER-CS checks.
- A repeatable MariaDB index benchmark and deployment guides.

### Fixed

- Separate direct links from the cached home page and compare normalized settings on the final guest access check.
- Preserve unique anchors and normalize line breaks in headings.
- Remove residual package settings after native uninstall on affected Concrete versions. Upgrades preserve existing selections. Uninstalling removes page choices and leaves private files on disk.

## 0.2.0 - 2026-12-15

### Added

- First tagged release with explicit Markdown URLs, native sitemap selection, page overrides and a guest-readable index.
- Optional MariaDB index snapshots, a CLI warmer and concurrent revocation tests.
