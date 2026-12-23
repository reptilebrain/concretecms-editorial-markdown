# Index performance

The measurements below concern scheduled full exports. In incremental mode the text index checks all candidates in batches on each request. Its cost grows with the site. Prefer paginated JSON for large collections. On-demand lists use [bounded pagination](configuration.md#direct-discovery) and need no snapshot or warmer. For stored indexes, start with live validation. Consider a snapshot for a large, mostly static index only after measuring it on a representative copy. A small editorial site with large unrelated tables can spend more time checking the database than reading the pages. Benchmark the warmer separately because it also computes revisions when nothing changes.

## Measured on 2026-12-15

Disposable Concrete 9.5.7, Atomik blank, PHP 8.3.6 CLI and MariaDB 11.4. These historical tests predate 0.4.1. We used synthetic public pages and varied an unrelated InnoDB table independently, with 512 payload bytes per row. The 27 and 171 link sizes mirror historical HardHQ and Nordic Forest Echoes exports. These databases do not contain production data.

Times in milliseconds measure the PHP operation after CMS bootstrap, including database waits. Revision measures IndexRevision::read alone. Cold is one index read after rebuilding or changing database state. Other times are medians of five fresh CLI processes per mode, alternating live and snapshot order. Warm describes an attempted reuse. The case with 65,537 extra records always fell back. All modes returned identical index bytes per scenario.

| Links | Added rows | Revision | Live | Cold | Warm or fallback |
|---:|---:|---:|---:|---:|---:|
| 2 | 0 | 323 | 79 | 796 | 419 |
| 27 | 0 | 411 | 338 | 977 | 453 |
| 171 | 0 | 436 | 1,784 | 2,543 | 641 |
| 27 | 25,000 | 1,123 | 411 | 2,298 | 1,129 |
| 27 | 65,537 | 1,895 | 453 | 1,966 | 2,390 |

Median database session counters and incremental PHP peak memory are shown as **live / warm or fallback**. Questions excludes the status probe. Rows_read counts logical reads. It does not measure physical disk bytes or server CPU.

| Links | Added rows | Questions | Rows read | Peak MiB |
|---:|---:|---:|---:|---:|
| 2 | 0 | 60 / 8 | 359 / 3,681 | 6.50 / 2.98 |
| 27 | 0 | 385 / 58 | 734 / 3,958 | 6.85 / 3.01 |
| 171 | 0 | 2,257 / 346 | 2,894 / 5,548 | 11.14 / 3.21 |
| 27 | 25,000 | 385 / 58 | 734 / 28,960 | 6.85 / 3.01 |
| 27 | 65,537 | 385 / 389 | 734 / 70,233 | 6.85 / 6.85 |

Before the capacity check was added, each isolated fingerprint used four statements, about 2.97 MiB additional PHP memory and 15 disk temporary tables in this setup. Live reads created zero disk temporary tables. The server's own memory usage is outside the PHP measurement. Cold snapshot creation can perform two fingerprints and validate all entries. Five samples do not establish tail latency or a general crossover threshold.

## Why size matters

IndexRevision enumerates base tables, excluding Logs, Sessions, SystemDatabaseQueryLog and the package’s export and queue bookkeeping tables. MariaDB hashes row values, sorts the hashes and combines them per table. Unrelated writes can invalidate a snapshot. A warm read still checks prepared bytes and route collisions for each candidate. Individual Markdown URLs always use live validation.

The per-table concatenation cap is 4,194,304 bytes. Each SHA-256 hex digest uses 64 bytes. Before reading column metadata, the package lists base tables and runs one combined query to check whether any included table has a 65,537th row. If so, the reader skips hashing and sorting entirely and validates the links live. The probe can still read up to 65,537 rows per table. It cannot authorize reuse. Tables can grow between statements, so the full fingerprint still verifies the exact digest length against the row count in the same statement. A null revision forces live validation. Keep snapshots disabled in that situation. Never remove the length check, omit permission tables or trust a stale revision to lower latency.

Use live mode for timed permissions, external data sources, untracked code, high write rates or unverified databases. Include every additional input in the revision model before opting in. Do not rely on the excluded bookkeeping tables in adapters.

## Reproduce

From a full checkout with [test prerequisites](development.md), install the locked dependencies and run:

```sh
MARKDOWN_BENCHMARK=1 bash tests/integration/run.sh | tee benchmark.log
```

This opt-in path creates a disposable database and synthetic data instead of running the revocation race. It prints JSON measurements. Compare index digests within each scenario, exclude the revision digest from body comparisons and record fallbacks separately. Measure ordinary HTTP traffic independently. The [release checklist](release-readiness.md) describes the longer end-to-end protocol.

## Optional HTML discovery

On 19 December 2026 the isolated Concrete 9.5.8 compatibility image (PHP 8.4.27) served the direct Dashboard fixture at `/index.php/example` over loopback. The PHP development server used one process. A temporary counter at the Markdown conversion entry point measured 11 conversions on 11 consecutive anonymous HTML GETs before fingerprint reuse and one on 11 with the persistent Concrete expensive cache. The default object cache remained request-local and gave 11 on 11. Separate runs had different server load and cannot establish a latency improvement.

A second test on one installation alternated the order of the old and new DirectReader and Discovery implementations. Both used the same counter. After one warm-up per implementation, 16 pairs of anonymous HTML GETs returned a Markdown link. The median curl total was 230.4 ms before and 220.5 ms after. The median paired saving was 9.6 ms, with 11 of 16 pairs faster. Old and new performed 16 and zero final conversions respectively during these warm requests. The timer excludes swapping the two source files. This is a small text fixture on a shared host, not a production estimate.

Only the successful conversion fingerprint is reusable. Both live source reads still include block extraction and permission checks. Measure HTML and Markdown separately on representative content. Scheduled and incremental exports do not perform this direct conversion on HTML requests. Reusable public HTML keeps its cache policy and omits the hint.
