"""Reject partial runs and apples-to-oranges result sizes."""
import collections
import sys
from summary import records

document = 'station-1.md'
text = 'llms-index.txt'
tree = 'llms-index.txt?tree=@'
catalog = 'markdown/pages'
html = 'station-1'
expected = {}


def expect(profile, path, warm, paired, cold=1):
    for series, count in [('cold', cold), ('warm', warm), ('pair', paired)]:
        if count:
            expected[profile, path, series] = count


for mode in ('direct', 'scheduled', 'cli', 'fpm'):
    extra = [html] if mode == 'direct' else [tree] if mode in ('cli', 'fpm') else []
    for route in [document, text, catalog, *extra]:
        for size in (10, 100):
            expect(f'half-{size}-{mode}', route, 10, 4)
        if route in (document, html, tree):
            expect(f'one-100-{mode}', route, 10, 4)
        if route == text and mode in ('cli', 'fpm'):
            expect(f'onereuse-1000-{mode}', route, 2, 0)
        else:
            expect(f'one-1000-{mode}', route, 4, 2)
for mode in ('cli', 'fpm'):
    expect(f'controlreuse-1000-{mode}', document, 10, 4, 5)
expect('off-1000-fpm', document, 10, 4)

observed = collections.Counter()
for filename in sys.argv[1:]:
    for label, route, kind, times, cpu, sql, entries, length, samples in records(filename):
        quota, size, mode = label.split('-')
        count = int(size)
        if route in (document, html):
            count = 1
        elif route == tree:
            count = min(count, 50)
        elif route == catalog or mode == 'direct':
            count = min(count, 25 if mode in ('cli', 'fpm') else 24)
        if count != entries or not length or min(times) <= 0 or min(cpu, sql) <= 0:
            sys.exit(f'Invalid measurement for {label} {route}, got {entries} entries')
        if len(times) != (2 if kind == 'pair' else 1):
            sys.exit(f'Wrong concurrency for {label} {route} {kind}')
        observed[label, route, kind] += len(times)

if observed != expected:
    sys.exit('Incomplete or unexpected measurement groups')
print(f'{sum(observed.values())} responses in {len(observed)} groups')
