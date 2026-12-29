# Delivery and index performance

See [Guest verification on 0.6.5](verification-cost.md) for a comparison of CLI and dedicated PHP-FPM, including the cost of loading Concrete.

## HTML and Markdown on 0.6.4

On 29 December 2026 two short pages produced smaller Markdown bodies than the corresponding HTML. The incremental reader with the CLI verifier took longer than HTML on both. The section root was the most expensive request on this tiny site. This fixture has no large branch for section browsing to skip.

### Test conditions

- Editorial Markdown 0.6.4 Dashboard ZIP (SHA-256 `4f5ff51273895b415e85716f415df1f53504ab70837027e44bf53cd5ef997af5`), [fixture revision ad6230e](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/ad6230e74526beb1a842b5668f65bba5d594e710/tests/integration), Concrete 9.5.8 (`a7025bf9`), PHP 8.4.27, MariaDB 11.4.8.
- Fresh Atomik Blank in two network-isolated containers, each capped at half a CPU and 1 GiB RAM. Single PHP development server, loopback HTTP, no proxy, TLS, CDN, page warmer or client cache. Default installation caches retained. No cache-hit instrumentation. Anonymous GET, concurrency one.
- Home and two children, two eligible documents. Main only, tolerant policy, Pretty URLs, pages and text index enabled, JSON and HTML hints off. Scheduled full rebuild with live validation. Incremental with independent PHP CLI checks.
- 176 successful requests in the order below. Each row starts a fresh web process. **Cold** is its first completed request with database and host caches retained. **Warm** describes the next ten in that same process. Times are curl total milliseconds rounded to whole numbers. No concurrent clients or background exports during sampling.
- Bytes count the response body only. HTTP used identity encoding. Gzip is an offline level-6 compression of each body, excluding HTTP headers. It can expand very small responses. No browser assets, image fetches or token estimates are included.

| Method | Path | Raw B | Gzip B | Cold ms | Warm median ms | Warm min–max ms |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| On demand | `/example` | 3398 | 1122 | 872 | 205 | 135–226 |
| On demand | `/example.md` | 124 | 135 | 780 | 182 | 97–204 |
| On demand | `/second` | 4615 | 1474 | 892 | 210 | 181–276 |
| On demand | `/second.md` | 264 | 240 | 804 | 194 | 128–252 |
| On demand | `/llms-index.txt` | 133 | 115 | 942 | 209 | 171–317 |
| Scheduled | `/example` | 3398 | 1122 | 852 | 205 | 154–232 |
| Scheduled | `/example.md` | 124 | 135 | 740 | 126 | 48–175 |
| Scheduled | `/second` | 4615 | 1474 | 895 | 210 | 173–267 |
| Scheduled | `/second.md` | 264 | 240 | 750 | 106 | 50–173 |
| Scheduled | `/llms-index.txt` | 176 | 148 | 787 | 95 | 52–102 |
| Incremental | `/example` | 3398 | 1122 | 909 | 206 | 119–260 |
| Incremental | `/example.md` | 124 | 135 | 1385 | 799 | 735–817 |
| Incremental | `/second` | 4615 | 1474 | 868 | 229 | 136–280 |
| Incremental | `/second.md` | 264 | 240 | 1507 | 814 | 761–868 |
| Incremental | `/llms-index.txt` | 176 | 148 | 1490 | 847 | 772–906 |
| Incremental | `/llms-index.txt?tree=@` | 297 | 192 | 2768 | 2192 | 2014–2278 |

Both formats retained the sample sentence on every page request. Example Markdown contained the title, original URL, language, date and one paragraph. Second also retained the separator, Workshop map link and static text. The search widget was skipped. The form-bearing HTML block (including “Unmapped HTML”) became an omission notice. The output excludes theme markup and interactive controls. Byte differences therefore include differences in content. The direct list fit in one response. The incremental complete list and section root expose different navigation.

The scheduled rebuild reviewed three pages and wrote two documents in 805 ms wall time (399 ms user + system CPU). The incremental invocation processed two jobs and checked three pages in 731 ms (372 ms CPU). Each was timed once including CLI startup. Database CPU and per-request verifier CPU were not isolated.

### Repeat on a disposable site

Use an empty local database, an isolated copy of the CMS and the verified Dashboard ZIP. Run from the web root with a writable private parent directory. Use the [integration fixture](https://github.com/reptilebrain/concretecms-editorial-markdown/blob/ad6230e74526beb1a842b5668f65bba5d594e710/tests/integration/fixture.php) and its sibling router from the revision above. The fixture changes permissions and content. Never run it on a live site.

1. Install Atomik Blank at `http://127.0.0.1:8901/` in English (UTC), with a new database. Set `suite` to the absolute path of the checkout’s `tests/integration` directory. Seed before installing the package.

```bash
export MARKDOWN_TEST_DIR="$(mktemp -d)"
export EDITORIAL_MARKDOWN_WARM_ORIGIN=http://127.0.0.1:8901
php concrete/bin/concrete c5:exec "$suite/fixture.php" dashboard-seed
```

2. Complete [Getting started](getting-started.md) with the seeded Example page, including exclusion and restoration. Pause publishing. In this disposable copy run the following to enable rewriting and add the mixed blocks to Second.

```bash
php concrete/bin/concrete c5:exec "$suite/fixture.php" dashboard-pretty
php concrete/bin/concrete c5:exec "$suite/fixture.php" dashboard-unsupported
```

3. Use a private test configuration for the CLI verifier with prefix `/markdown` and a generated site-local key as in [optional discovery](installation.md#optional-paginated-discovery). Save each [update method](delivery-modes.md) in table order with the settings above. Stop the setup server before measuring. For scheduled delivery run `time php concrete/bin/concrete task:export-editorial-markdown --rebuild`. For incremental delivery run `time php concrete/bin/concrete task:export-editorial-markdown --incremental` and confirm the queue is empty.
4. For each row start `php -S 127.0.0.1:8901 -t . "$suite/router.php"` in one terminal. In another set `path` to the table entry including the leading slash. Run this sample loop and stop that server before the next row.

```bash
set -eu
body=$(mktemp)
for i in {0..10}; do
  curl --noproxy '*' -fsS -o "$body" -w "$i %{http_code} %{size_download} %{time_total} " \
    "http://127.0.0.1:8901$path"
  php -r 'echo strlen(gzencode(file_get_contents($argv[1]), 6)), PHP_EOL;' "$body"
done
cat "$body"
rm -f "$body"
```

Compare editorial text in each pair. Convert seconds to milliseconds and take the median of samples 1–10. Resource limits, startup, cache hits and content mix can change the ranking. Recheck on a representative isolated copy before choosing a delivery method.

## Choosing an index

The [December 15 measurements](#measured-on-2026-12-15) concern scheduled full exports. In incremental mode the text index checks all candidates in batches on each request. Its cost grows with the site. Prefer paginated JSON for large collections. On-demand lists use [bounded pagination](discovery.md#direct-discovery) and need no snapshot or warmer. For stored indexes, start with live validation. Consider a snapshot for a large, mostly static index only after measuring it on a representative copy. A small editorial site with large unrelated tables can spend more time checking the database than reading the pages. Benchmark the warmer separately because it also computes revisions when nothing changes.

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

[Documentation by task](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/docs)
