#!/usr/bin/env python3
"""Focused runtime control; does not regenerate SDKs or rerun the full API suite.

Both runtimes execute the same current legacy SDK; separate uses the current SDK.
Shared production dependencies and PHP build must be identical. Class maps for the
runtime are refused so a selected PSR-4 source cannot be silently ignored.
"""
import argparse
import hashlib
import json
from pathlib import Path
import platform
import statistics
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('before_runtime_src', type=Path)
parser.add_argument('current_runtime_src', type=Path)
parser.add_argument('legacy_sdk', type=Path)
parser.add_argument('separate_sdk', type=Path)
parser.add_argument('output', type=Path)
parser.add_argument('--runs', type=int, default=21)
args = parser.parse_args()
if args.runs < 4:
    parser.error('--runs must be at least 4 to report quartiles')
variants = [
    ('runtime-2.0-legacy', args.before_runtime_src.resolve(), args.legacy_sdk.resolve(), 'legacy'),
    ('runtime-current-legacy', args.current_runtime_src.resolve(), args.legacy_sdk.resolve(), 'legacy'),
    ('runtime-current-separate', args.current_runtime_src.resolve(), args.separate_sdk.resolve(), 'ours'),
]
output = args.output.resolve()
if output.exists() and any(output.iterdir()):
    parser.error('output must be empty so each variant starts with a fresh file cache')
output.mkdir(parents=True, exist_ok=True)
entry = Path(__file__).with_suffix('.php').resolve()

def sample(variant):
    name, runtime, sdk, mode = variant
    cache = output / name
    cache.mkdir(exist_ok=True)
    command = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_cache=' + str(cache),
               '-d', 'opcache.file_cache_only=1', str(entry), str(runtime), str(sdk), mode]
    return json.loads(subprocess.check_output(command, text=True))

for variant in variants:
    sample(variant)
    sample(variant)
rows = []
for trial in range(args.runs):
    for variant in variants[trial % 3:] + variants[:trial % 3]:
        row = sample(variant)
        row.update(variant=variant[0], trial=trial + 1)
        rows.append(row)
(output / 'raw.jsonl').write_text(''.join(json.dumps(r) + '\n' for r in rows))
lines = ['| Variant | Median init + first ms | IQR ms |', '| --- | ---: | --- |']
for name, *_ in variants:
    values = [r['init_ms'] + r['first_ms'] for r in rows if r['variant'] == name]
    q1, _, q3 = statistics.quantiles(values, n=4)
    lines.append(f'| {name} | {statistics.median(values):.3f} | {q1:.3f}–{q3:.3f} |')
(output / 'SUMMARY.md').write_text('\n'.join(lines) + '\n')
manifest = dict(php=subprocess.check_output(['php', '-v'], text=True).splitlines()[0],
                platform=platform.platform(), runs=args.runs, warmups_per_variant=2,
                source_sha256={name: {str(p.relative_to(src)): hashlib.sha256(p.read_bytes()).hexdigest()
                                      for p in sorted(src.rglob('*.php'))}
                               for name, src in [('before', args.before_runtime_src.resolve()),
                                                 ('after', args.current_runtime_src.resolve())]})
(output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
print('\n'.join(lines))
