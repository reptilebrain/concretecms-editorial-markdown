# Guest verification on 0.6.5

If you use incremental delivery and can operate a [dedicated private PHP-FPM pool](installation.md#private-fpm-verifier), test that option first. On our 100-document fixture the median warm read fell from **815 to 206 ms**. Both methods made one independent guest check. The first request after a pool restart was slower with FPM. Infrequent traffic and idle worker shutdowns can change the trade-off.

For a small site, compare [on-demand and scheduled delivery](delivery-modes.md) against your update and discovery needs. They have different capabilities. Neither provides the incremental section tree.

## Reading the results

On 29 December 2026 we tested the [0.6.5 Dashboard ZIP](https://github.com/reptilebrain/concretecms-editorial-markdown/releases/tag/v0.6.5) on Concrete 9.5.8, PHP 8.4.27 and MariaDB 11.4.8. The [0.6.4 study](performance.md#html-and-markdown-on-064) used different pages and a single web server process. These are separate experiments. The similar CLI timings do not establish a version regression.

An empty Atomik Blank home had public children with one short Content block each in Main. We enabled advanced permissions, Pretty URLs, text and JSON discovery and tolerant conversion. The measured HTML page and its Markdown version contain the same test sentence. Each stored series followed export. There were no concurrent edits, export jobs or permission changes.

### 100 documents with half a CPU

Times in ms. Cold is one request after restarting the web server and, where used, the verifier pool. Warm is ten sequential requests. Pair is the median of four responses from two waves of two simultaneous clients. Calls count independent guest checks. Each CLI check starts a process. Each FPM check uses an existing worker.

| Request | Entries | Cold | Warm median | Warm p95 | Pair | App CPU ms | DB questions | Calls |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| HTML | 1 | 1469.7 | 164.0 | 221.0 | 202.6 | 83.4 | 121 | 0 |
| On demand document | 1 | 1082.8 | 153.4 | 195.3 | 209.2 | 72.6 | 95 | 0 |
| On demand JSON | 24 | 1828.8 | 1087.6 | 1278.8 | 2230.5 | 542.7 | 1661 | 0 |
| On demand text | 24 | 2108.7 | 1064.9 | 1265.5 | 1952.4 | 524.0 | 1661 | 0 |
| Scheduled document | 1 | 881.0 | 107.0 | 140.1 | 124.1 | 54.0 | 52 | 0 |
| Scheduled JSON | 24 | 2395.8 | 1237.5 | 1797.3 | 2419.8 | 618.8 | 2274 | 0 |
| Scheduled text | 100 | 1803.2 | 1239.6 | 1604.1 | 2168.9 | 618.1 | 1339 | 0 |
| CLI document | 1 | 1467.1 | 814.9 | 1097.5 | 1265.0 | 413.7 | 113 | 1 |
| CLI JSON | 25 | 1971.7 | 1271.3 | 1513.7 | 1929.8 | 635.7 | 646 | 1 |
| CLI text | 100 | 6047.9 | 4804.8 | 5234.2 | 7594.5 | 2402.8 | 2368 | 4 |
| CLI tree root | 50 | 4119.0 | 3212.5 | 3381.3 | 6382.5 | 1607.6 | 1295 | 3 |
| FPM document | 1 | 1846.6 | 206.2 | 291.2 | 301.3 | 105.2 | 106 | 1 |
| FPM JSON | 25 | 1987.6 | 649.8 | 807.6 | 1077.4 | 324.2 | 415 | 1 |
| FPM text | 100 | 3273.3 | 1684.8 | 2167.7 | 3509.5 | 841.3 | 1369 | 2 |
| FPM tree root | 50 | 2633.2 | 1285.9 | 1470.1 | 2028.0 | 642.2 | 837 | 3 |

HTML is `/station-1` with the package in on-demand mode. The document is `/station-1.md`. JSON measures the first response of `/markdown/pages`. Text measures `/llms-index.txt`. Scheduled and incremental text return all eligible links. On demand only returns the first window at this size. The empty home consumes a candidate slot in some windows. The section root `/llms-index.txt?tree=@` returns up to 50 candidates. A single page of links is not a full traversal.

## Where the time goes

We timed ten rounds of fresh processes at each CPU quota. The commands below are independent controls. Each includes process startup and exit. The empty Concrete task runs a no-op script through the same console entry point as the CLI guest check.

| Command | Half CPU wall ms | Half CPU app ms | One CPU wall ms | One CPU app ms | DB questions |
| --- | ---: | ---: | ---: | ---: | ---: |
| Empty PHP without ini | 20.1 | 19.7 | 16.7 | 16.7 | 0 |
| Empty PHP with normal extensions | 26.8 | 24.9 | 23.9 | 23.8 | 0 |
| Load the site Composer autoloader | 116.7 | 68.4 | 50.7 | 50.6 | 0 |
| Empty Concrete c5:exec | 517.6 | 263.0 | 242.6 | 241.5 | 10 |
| Same command with CLI OPcache enabled | 900.9 | 453.9 | 411.7 | 410.7 | 10 |

Loading the application and dispatching a console command dominate the cost of starting an empty interpreter. The no-op time includes framework, site and package initialization. It does not isolate a single Concrete method. Enabling OPcache separately in each short-lived process made this control slower. The test did not use a persistent file cache.

### Why validation repeats

- [ExportReader](../editorial_markdown/src/ExportReader.php) checks the selected page, current version and stored digest. [ArticleSource](../editorial_markdown/src/ArticleSource.php) checks live page, area and block access. [GuestVerifier](../editorial_markdown/src/GuestVerifier.php) validates independently and returns an identity. The front end rereads the row to catch replacement or withdrawal during verification. The final lookup is not another CLI launch.
- [CatalogScan](../editorial_markdown/src/CatalogScan.php) compares local results against a separate guest scan because Concrete can cache permissions within a request. FPM still executes an independent request. For up to 50 selected IDs it can also group path, version, attribute and placement work. This helps explain why list query counts differ even when the number of calls agrees.
- [ExportStore](../editorial_markdown/src/ExportStore.php) consumes the lookahead in the complete incremental index. With dense eligible rows, a nonempty call can cover 26 documents for CLI or 50 for FPM. Filtering and empty windows affect actual counts.
- [TreeIndex](../editorial_markdown/src/TreeIndex.php) checks the children and breadcrumb trail. A home without Markdown also requires proof of a visible child before showing its section. A guessed branch must not disclose a private-only section. Three calls here are specific to this fixture.

A separate diagnostic at one CPU timed entry to `GuestVerifier::evaluate` from PHP request start. Across eight warm document checks, the median was **220.2 ms with CLI and 26.8 ms with FPM**. This includes request setup and dispatch before evaluating the document. It excludes parent work, process creation before PHP starts timing, evaluation itself and shutdown. Nine CLI document requests used nine distinct verifier PIDs. FPM alternated between two workers. For the 100-document index the observed batches were 26, 26, 26 and 22 versus 50 and 50. On both backends the root verified 50 children, one trail ID and one child witness.

## CPU quota and memory

Only the app quota changed. The database retained half a CPU. Same site and routes, sequential runs, ten warm requests at each setting.

| Route | Half CPU median ms | One CPU median ms | App CPU ms at one CPU |
| --- | ---: | ---: | ---: |
| HTML | 164.0 | 99.1 | 73.1 |
| On demand | 153.4 | 65.1 | 46.7 |
| Scheduled | 107.0 | 54.8 | 42.4 |
| Incremental CLI | 814.9 | 409.9 | 384.5 |
| Incremental FPM | 206.2 | 133.3 | 106.9 |
| CLI tree root | 3212.5 | 1869.1 | 1522.2 |
| FPM tree root | 1285.9 | 791.0 | 546.5 |

The CLI document penalty relative to FPM narrowed from 3.95× to 3.08×. The smaller quota amplified the gap. A large CPU difference remains even at the higher quota. Shared host load, fixed test order and CPU scheduling can affect individual timings. The quota change cannot explain every difference from earlier measurements.

At half a CPU and 100 documents the highest recorded PHP allocations per warm document request were 6 MiB in the CLI-backed front end and 32.5 MiB in its child. FPM-backed delivery recorded 6 MiB in the front end and 6 MiB in the guest. The app supplied two persistent FPM workers. These figures exclude shared OPcache, idle workers and native allocations. They cannot be added to estimate host memory. Budget pool memory separately.

## Scale and concurrency

At half a CPU, going from 10 to 100 documents barely changed warm document medians. CLI went from 812.9 to 814.9 ms and FPM from 208.2 to 206.2 ms. The full index grew from 979.2 to 4,804.8 ms with CLI and from 356.2 to 1,684.8 ms with FPM. Independent calls grew from one to four and from one to two, respectively. The 10-child tree took 2,352.1 ms with CLI and 578.4 ms with FPM. Section browsing saves work when the alternative is a much larger full scan.

At 100 documents, two simultaneous clients raised the median complete-index latency from 4.80 to 7.59 seconds with CLI and from 1.68 to 3.51 seconds with FPM. These small bursts share the app CPU budget. The main cost remains live scanning and verification even when the response is only 5,466 bytes.

### 1,000 documents with one CPU

This scale check uses four warm requests and one pair per route, except for complete incremental indexes, which use two warm reads without pairs. Compare 10 with 100 at the same quota above. Do not infer linear scaling from the 100 to 1,000 comparison across quotas.

| Request | Entries | Warm median ms | Warm p95 ms | App CPU ms | DB questions | Calls |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| HTML | 1 | 110.1 | 133.2 | 78.0 | 121 | 0 |
| On demand document | 1 | 77.1 | 85.2 | 58.1 | 95 | 0 |
| On demand JSON | 24 | 847.7 | 945.8 | 492.6 | 1661 | 0 |
| On demand text | 24 | 625.4 | 633.2 | 380.1 | 1661 | 0 |
| Scheduled document | 1 | 53.4 | 60.9 | 40.7 | 52 | 0 |
| Scheduled JSON | 24 | 1321.6 | 1341.9 | 844.0 | 2274 | 0 |
| Scheduled text | 1000 | 7518.3 | 8584.9 | 4627.8 | 13039 | 0 |
| CLI document | 1 | 372.5 | 423.3 | 354.5 | 113 | 1 |
| CLI JSON | 25 | 761.0 | 817.7 | 575.3 | 646 | 1 |
| CLI tree root | 50 | 1878.0 | 2078.1 | 1505.8 | 1295 | 3 |
| FPM document | 1 | 124.0 | 144.1 | 104.7 | 106 | 1 |
| FPM JSON | 25 | 392.8 | 525.8 | 276.2 | 415 | 1 |
| FPM tree root | 50 | 784.8 | 794.7 | 517.2 | 837 | 3 |
| CLI text | 1000 | 29055.1 | 29233.4 | 22791.9 | 23263 | 39 |
| FPM text | 1000 | 12459.9 | 12692.2 | 8345.4 | 13249 | 20 |

For the same 1,000 links FPM saved about 16.6 seconds per warm complete index, yet still took 12.5 seconds and over 13,000 database statements. A caller seeking one section paid about 0.8 seconds for the first 50 children with FPM. That does not predict how long it would take to walk every section.

### Cold starts and OPcache

A separate 1,000-document control at one CPU repeated the document read after five restarts and measured ten warm reads after the first start. CLI cold median/p95 was 774.7/873.3 ms and FPM was 860.8/890.3 ms. Warm median/p95 was 406.3/441.1 ms for CLI and 136.5/164.6 ms for FPM. With only the verifier pool's OPcache disabled, warm FPM rose to 246.5/273.6 ms. Guest peak PHP allocation rose from 6 to 28 MiB. Bytecode reuse matters. The remaining difference also includes console versus web request setup and transport. A restart of both processes does not simulate every FPM idle policy.

## Decisions before changing code

| Action | Expected value | Risk | Complexity |
| --- | --- | --- | --- |
| Test the existing dedicated FPM option on incremental installations with steady traffic | High for warm reads, measured above | Medium. Match site configuration, protect the socket and monitor queue saturation and worker memory | Low to medium for operators with pool access |
| Prefer section links and bounded lists for targeted discovery | High for broad sites when callers need only one branch | Low. Keep the complete index available and measure actual crawler paths | Low |
| Measure request limits on expensive complete indexes | Protects capacity under concurrent reads, no single-request saving | Medium. Overly broad limits can block legitimate crawlers | Low |
| Prototype grouped independent CLI reads with the same bounded path checks as FPM | Potentially high for large indexes, little benefit to one document | Medium to high. Check cursor progress, timeouts, memory and changes during each batch | Medium |
| Investigate one independent round trip for multiple tree checks | Potentially high for a blank root | High. Parent, child and trail must still be authorized independently without exposing hidden branches | High |

Keep the default unchanged until deployment constraints and cold traffic have been assessed. Do not cache authorization results across requests, trust an earlier export or serve stale content on failure. Before any optimization, test immediate page, area, block and file revocation, withdrawal, exclusion, moves, version and generation changes during validation, verifier failure, empty denials, GET/HEAD parity and cache headers. Recheck query counts and output identity. These timing runs exercise successful reads only.

[Issue #15](https://github.com/reptilebrain/concretecms-editorial-markdown/issues/15) concerns the interval between publication and export. Faster validation cannot make an unavailable export current. See the [separate publication timing experiments](publication-timing.md). [Issue #30](https://github.com/reptilebrain/concretecms-editorial-markdown/issues/30) tracks the missing documentation landing page in manual archives. Keep the replay kit outside those release bundles.

## Measurement boundaries

The [replay kit and results](https://github.com/reptilebrain/concretecms-editorial-markdown/tree/main/benchmarks/verification-065) include the per-route CSV, command measurements and diagnostic traces. The kit requires a local integration image or equivalent. The study ran on an Intel Core i7-2600K with separate 1 GiB app and DB limits, a PHP development server with two configured workers, a private two-worker FPM pool and an isolated loopback client. The front end remained the same when switching the guest backend. There was no CDN, proxy, TLS, browser asset loading or external HTTP traffic.

- Cold starts reset PHP processes for each route. The OS, CMS disk caches and database remain warm. Warm uses the same server after its first request. The client times the complete response. Two simultaneous requests give a contention check, not a throughput or saturation test.
- p95 uses nearest rank. At these sample sizes it equals the maximum. A single cold observation has no useful tail estimate. Use longer repeated trials before setting service targets.
- App CPU is the cgroup usage delta, including the loopback client, web and verifier processes, excluding MariaDB. DB questions are the global MariaDB Questions delta minus the observer query in a dedicated database. This counts client statements including transaction and setup commands. It does not measure DB CPU, distinct query shapes or internal operations. Concurrent CPU and questions are wave totals divided by the number of clients.
- PHP shutdown probes count guest executions and record peak allocated memory per role. Finishing work can cross the response boundary. Use group medians for call counts and group maxima for memory. Exclude front-end memory samples from waves where web shutdown counts differ from client counts. Zero marks missing memory data. Guest elapsed times overlap front-end waiting time.

The published HTTP data contain 705 successful responses in 163 groups, including 52 HTML responses and 653 package responses with no-store. There were 840 guest executions. Guest call counts matched expectations in every wave. Web shutdown counts differed from client counts in 14 waves. Their front-end memory samples were excluded. The separate diagnostic and command controls are outside those totals.
