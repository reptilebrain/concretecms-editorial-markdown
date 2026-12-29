"""Summarize waves of requests without counting setup output."""
import collections
import csv
import json
import math
import statistics
import sys


def records(filename):
    with open(filename) as source:
        for line in source:
            if line.startswith('["'):
                yield json.loads(line)


def summary(files):
    groups = collections.defaultdict(list)
    for filename in files:
        for label, route, kind, latencies, cpu, sql, entries, size, samples in records(filename):
            processes = [sample.split() for sample in samples]
            web = [p for p in processes if p[0] == 'cli-server']
            guests = [p for p in processes if p[0] != 'cli-server']
            n = len(latencies)
            # Late web shutdown records can land in the next wave.
            if len(web) != n:
                web = []
            groups[label, route, kind].append((
                latencies, cpu / 1000 / n, sql / n, entries, len(guests) / n,
                max((int(p[2]) / 1048576 for p in web), default=0),
                max((int(p[2]) / 1048576 for p in guests), default=0),
                [float(p[6]) for p in guests], size,
            ))
    yield ['profile', 'route', 'series', 'n', 'median_ms', 'p95_ms',
           'app_cpu_ms_per_req', 'questions_per_req', 'entries', 'guest_calls_per_req',
           'web_php_peak_MiB', 'guest_php_peak_MiB', 'guest_ms_per_call', 'bytes']
    median = statistics.median
    for key, waves in groups.items():
        durations, cpus, questions, entries, calls, web, guest, times, sizes = zip(*waves)
        values = sorted(t for wave in durations for t in wave)
        elapsed = [t for wave in times for t in wave]
        yield [*key, len(values), round(median(values), 1),
               round(values[math.ceil(0.95 * len(values)) - 1], 1),
               round(median(cpus), 1), median(questions), median(entries), median(calls),
               max(web), max(guest), round(median(elapsed), 1) if elapsed else 0, median(sizes)]


if __name__ == '__main__':
    csv.writer(sys.stdout, lineterminator='\n').writerows(summary(sys.argv[1:]))
