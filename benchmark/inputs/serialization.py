#!/usr/bin/env python3
"""Compare pre-refactor separate/legacy inputs with object-owned serialization.

Usage: serialization.py BEFORE_RUNTIME AFTER_RUNTIME BEFORE_SDK_ROOT AFTER_SDK OUTPUT
BEFORE_SDK_ROOT has separate/ and legacy/ SDKs with namespace Inputs; AFTER_SDK is
also namespace Inputs. All use the same dependency loader for warm-path attribution.
See breakdown-entry.php: every call checks identical request bytes, not just speed.
"""
import hashlib
import json
import os
from pathlib import Path
import platform
import statistics
import subprocess
import sys

before, after, before_sdk, after_sdk, output = [Path(p).resolve() for p in sys.argv[1:6]]
output.mkdir(parents=True, exist_ok=True)
variants = [
    ('legacy-before', before, before_sdk / 'legacy', 'legacy'),
    ('separate-before', before, before_sdk / 'separate', 'ours'),
    ('owned-serialization', after, after_sdk, 'ours'),
    ('legacy-current-runtime', after, before_sdk / 'legacy', 'legacy'),
]
runs = int(os.environ.get('RUNS', '21'))
calls = int(os.environ.get('CALLS', '20000'))
rows = []
with (output / 'raw.jsonl').open('w') as stream:
    for trial in range(runs):
        order = variants[trial % 4:] + variants[:trial % 4]
        for scenario in ['form', 'json', 'query-header-cookie']:
            for name, runtime, sdk, mode in order:
                args = ['php', '-d', 'opcache.enable_cli=0', str(Path(__file__).with_name('breakdown-entry.php')),
                        str(runtime / 'src'), mode, scenario, str(sdk), str(calls)]
                result = subprocess.run(args, text=True, capture_output=True, check=True)
                row = json.loads(result.stdout)
                row.update(variant=name, trial=trial + 1)
                rows.append(row)
                stream.write(json.dumps(row) + '\n')
                stream.flush()
        print(f'{trial + 1}/{runs} trials', flush=True)
lines = ['# Object-owned serialization: warm request preparation', '',
         f'{runs} rotating, interleaved trials; {calls:,} calls per sample; OPcache disabled.', '',
         '| Scenario | Legacy before µs | Separate before µs | Owned serialization µs | Legacy current runtime µs |',
         '| --- | ---: | ---: | ---: | ---: |']
for scenario in ['form', 'json', 'query-header-cookie']:
    medians = [statistics.median(r['us_per_call'] for r in rows if r['variant'] == name and r['scenario'] == 'write/' + scenario) for name, *_ in variants]
    lines.append('| ' + scenario + ' | ' + ' | '.join(f'{v:.3f}' for v in medians) + ' |')
(output / 'REPORT.md').write_text('\n'.join(lines) + '\n')
manifest = dict(php=subprocess.check_output(['php','-v'],text=True).splitlines()[0],platform=platform.platform(),runs=runs,calls_per_sample=calls,samples=len(rows),
    sources={name: {str(p.relative_to(runtime)):hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted((runtime/'src').rglob('*.php'))} for name,runtime in [('before',before),('after',after)]})
(output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
print('\n'.join(lines))
