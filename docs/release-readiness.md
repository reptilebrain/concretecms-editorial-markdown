# Release readiness

## 0.4.1

This repository starts with a new Git history. Earlier versions in the changelog describe the package lineage. No previous release artifacts or tags are published here.

## Required version matrix

Run the [compatibility matrix](development.md#required-compatibility-matrix) on clean installations of Concrete CMS 9.5.5, 9.5.6, 9.5.7 and 9.5.8. The pinned 9.5.6 distribution reports 9.5.5 internally. Compare its Composer revision with the expected version before accepting the result.

Run `bash scripts/release-matrix.sh --check` from a source checkout. The receipt in `tests/compatibility.txt` must match the committed inputs. Check the following before publishing.

- Verify fresh installation, upgrades, saved settings, uninstallation and reinstall.
- Exercise all three delivery modes, guest access, catalogue pagination and queue recovery.
- Verify that newly rendered private HTML can advertise the document. Full-page cache hits bypass package loading and omit the link. Verify revocation at the document URL.
- Check the ZIP and Composer tests, PHP syntax, PER-CS and the dependency audit on the release commit.
- Review the draft, download all archives, compare SHA-256 digests and install the exact builds on isolated staging. Repeat withdrawal tests through a representative proxy.

## Operational note

Earlier tests with a two-second PHP-FPM idle timeout intermittently withheld an expected document on 9.5.7. The cause remains open. Test a cold request after the configured idle timeout and verify the Dashboard save redirect when switching modes. Keep guest checks enabled.
