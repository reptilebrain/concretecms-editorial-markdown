# Publication timing for incremental Markdown

## Finding

Can a signed-out reader get the newly approved Markdown on the first request while export is running? On one shared host, **pending3 returned the correct document on the first GET in 12 of 12 observed overlaps**. In the three trials common to all prototypes, pending1 and pending2 each returned three initial empty 404s.

The successful first response could still take over three seconds. Keep [issue #15](https://github.com/reptilebrain/concretecms-editorial-markdown/issues/15) open. These experimental builds provide evidence about correctness under one workload. They establish neither a latency improvement nor uninterrupted availability. Released 0.6.6 does not include this option. For current installations see [troubleshooting](troubleshooting.md).

## Test identity

Three isolated runs on H1 on 30 December 2026, listed in execution order. Times are first host samples in CET. Each run used a fresh installation with eight candidate source files over the indicated Dashboard archive. The commits identify local prototypes.

| Run | Start | Candidate | Base | league/html-to-markdown | Experimental change |
| --- | --- | --- | --- | --- | --- |
| pending3 | 16:36:40 | `3d0a6ac` | 0.6.5 | 5.2.10 | Recheck the next generation inside the independent guest when pending work disappears |
| pending1 | 16:59:35 | `ac8f4d7` | 0.6.4 | 5.2.8 | Convert current content for an already exported URL while work is pending |
| pending2 | 17:02:37 | `08302f2` | 0.6.4 | 5.2.8 | Allow one verified stored read after a confirmed replacement |

## Environment H1

Inventory collected after the runs on the same day from the shared physical host, local container launcher and run records.

| Layer | Configuration |
| --- | --- |
| Physical CPU | Intel Core i7-2600K, 4 cores, 8 logical CPUs, 3.40 GHz nominal. Actual clock unknown |
| Board and memory | Gigabyte Z68X-UD3H-B3, 24 GiB DDR3 at 1333 MT/s (2 × 4 and 2 × 8 GiB) |
| Storage | Samsung SSD 850 SATA, 232.9 GiB, ext4, Docker overlay2 |
| Host | Ubuntu 24.04.5 LTS, Linux 6.8.0-155-generic, Docker 29.1.3, no VM |
| Application | Concrete CMS 9.5.8 (`a7025bf9`), Atomik Blank, PHP 8.4.27 built-in server with PHP_CLI_SERVER_WORKERS=2, CLI guest verification. OPcache state unknown |
| Database | MariaDB 11.4.13, data on a 1 GiB tmpfs |
| Network | One local curl client over isolated loopback, no proxy, CDN, published ports or external requests |

The web server, export command and guest verifier **shared one application container** capped at 0.40 CPU and 1536 MiB RAM. MariaDB had an independent identical budget. Neither container had additional swap allowance or CPU pinning. Each quota allowed 40% of one logical CPU's time on average. Physical core count alone overstates the resources available to the request.

## Method

1. Seed and export a public synthetic page. Check anonymous GET and HEAD on `/optics.md`. Change its text in a draft and require the previous approved response until approval.
2. With the experimental option absent, hold export for A as a control. For B–D launch the incremental command immediately after each approval. Poll with one sequential GET at a time, waiting 50 ms after a miss, up to 50 attempts.
3. Restart the test web server with the option enabled. Repeat immediate export for E–G. For H–J hold the worker until GET, HEAD and queue inspection finish. In J revoke and restore access before export. Compare each successful response with the stored bytes after export and check HTML.
4. In pending2 and pending3 also force changes during validation. In pending3 add controlled signal loss and nine further immediate trials R–Z. Keep these repeats separate from the shared comparison.

**Timer.** Subtract the recorded end of approval from the end of the first GET carrying the approved token. Both timestamps use the host wall clock. Include failed requests, polling delays and work overlapping the request. This measures when the client finished receiving current content. It cannot locate the exact instant access resumed. A first miss means an empty 404 on that first GET, even if a later GET succeeded.

## Results

One sample per approval. Each row includes all three trials in the indicated group. The shared trials used an already seeded site, with no controlled cold/warm split. The single reader overlapped at most one export. Ranges show the observed minimum and maximum. The samples are too small for a useful p95. Throughput was not measured.

| Run | Export and option | Median ms | Range ms | First misses | Total empty 404s during timed reads |
| --- | --- | ---: | ---: | ---: | ---: |
| pending1 | Immediate, off B–D | 3012.65 | 2895.88–3229.85 | 3/3 | 12 |
| pending2 | Immediate, off B–D | 2695.74 | 2681.13–2800.36 | 3/3 | 9 |
| pending3 | Immediate, off B–D | 3101.48 | 3093.54–3109.66 | 3/3 | 12 |
| pending1 | Immediate, on E–G | 3398.41 | 3325.33–3405.15 | 3/3 | 3 |
| pending2 | Immediate, on E–G | 3152.61 | 3089.87–3189.82 | 3/3 | 3 |
| pending3 | Immediate, on E–G | 3198.94 | 3147.20–3306.67 | 0/3 | 0 |
| pending1 | Held, on H–J | 1164.24 | 1123.01–1369.09 | 0/3 | 0 |
| pending2 | Held, on H–J | 1220.03 | 1181.33–1454.24 | 0/3 | 0 |
| pending3 | Held, on H–J | 1242.57 | 1214.87–1296.16 | 0/3 | 0 |

Pending3 R–Z had zero misses in nine trials, median 3205.12 ms (2913.89–3467.41). Combining only its enabled immediate trials E–G and R–Z gives **3202.03 ms across 12 approvals**. Each required one internal retry within the first HTTP request. In E–G the pending3 median exceeded its own disabled baseline by 97.46 ms (3.1% of B–D).

### Correctness and the race

- **Pending2.** All three initial E–G requests lacked guest proof. They finished with empty 404s 117.56–128.07 ms after the export command ended. No internal retry ran. The trace cannot establish why proof was missing.
- **Pending3.** In four of twelve immediate trials, including E–G, the guest had a valid conversion but found no pending work. It read the next generation again. Recovery required a ready replacement matching the site, page, path, approved version, source fingerprint and payload digest. The HTTP reader independently checked the replacement and its stability. Missing proof still denies delivery.
- **Forced cases.** K/L covered replacement before and after independent verification. M rejected revoked access and N rejected a second replacement. Pending3 P recovered after controlled signal loss. Q denied access when permission was revoked during that recovery. Both denial and subsequent recovery were checked.
- **All runs.** Stored digests matched across A–J. No draft or stale content was observed. All 264 Markdown responses carried `no-store` (66, 77 and 121 respectively). All 49 final queue inspections were clean. The original verifiers passed under their respective criteria, which allowed transient misses in the first two prototypes.

### Resource observations

Whole-host samples roughly every two seconds from installation through cleanup. I/O pressure is the peak Linux full I/O pressure average over ten seconds. These values include unrelated host activity.

| Run | Peak core temperature | Minimum available RAM | Peak full I/O pressure |
| --- | ---: | ---: | ---: |
| pending1 | 49 °C | 19244 MiB | 1.45% |
| pending2 | 52 °C | 19204 MiB | 3.44% |
| pending3 | 58 °C | 19143 MiB | 10.44% |

Pending3 host swap use grew by 1.75 MiB. Per-request CPU time, peak memory, process starts, SQL counts and throttling were not measured.

## Interpretation and next step

The controlled cases support a race between guest conversion and the worker consuming pending work. They cannot retrospectively prove the cause of every earlier 404. Run order, instrumentation, host load, base version and converter varied. Earlier VM observations are separate. [Steady-state guest verification](verification-cost.md) addresses a different question.

Keep the prototype disabled by default. Repeat against one current base and converter with CLI and dedicated PHP-FPM, concurrent readers, withdrawal, late approvals and missing proof. Count both initial misses and completed response times. A bounded retry may improve availability but adds validation work. Reject any approach that exposes a superseded or unauthorized document.

## Evidence

Private harness and raw logs retained separately. The platform source was archived from `6580ca3`. Its local image manifest indicated a modified build. All three launchers checked identical application and database image IDs. The following SHA-256 values identify the original artifacts for audit. These runs supply no release compatibility receipt.

| Artifact | SHA-256 |
| --- | --- |
| 0.6.4 Dashboard base | `4f5ff51273895b415e85716f415df1f53504ab70837027e44bf53cd5ef997af5` |
| 0.6.5 Dashboard base | `2f5399f331dd7eb4669e3328c8bd53883ebee990e261fa27cfb011818e54103a` |
| Application image | `9efb39a1ef0431ea6722ff01d87b072d0ceff3e349491193aacff5f1dbc456f2` |
| Database image | `823a099a93df6416c6c7ed33c79a2d43e92ffbd2ccc0e83973ef045f2dae1ac0` |
| pending1 result manifest | `4d8b6057d8a88e6c4176f6c3771484b6a6d464700d29d9dea1b6fe3c88c8d83f` |
| pending2 result manifest | `44c02cc9f1b5671745e8f500cd469db5baef8f0417e7c882d0bcb64b6c782780` |
| pending3 result manifest | `c363b7bb9904d020dc5c72c72a17a1c2c5e29009b6022c257e4e49442fd46b24` |
