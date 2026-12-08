#!/usr/bin/env python3
"""Ablate send-time validation and intermediate input construction; identical wire assertions.

Usage: python3 benchmark/inputs/breakdown.py CURRENT_RUNTIME FIXED_RUNTIME SDK_ROOT OUTPUT
SDK_ROOT contains separate/ and legacy/, both generated from separate-inputs-openapi31.json.
Run without Xdebug, OPcache or concurrent tests. Each sample starts a fresh PHP process.
"""
import json
import os
from pathlib import Path
import shutil
import statistics
import subprocess
import sys

current, fixed, sdk_root, output = map(lambda value: Path(value).resolve(), sys.argv[1:5])
output.mkdir(parents=True, exist_ok=True)
single = output / 'single-input'
shutil.copytree(fixed / 'src', single / 'src', dirs_exist_ok=True)
api = single / 'src/ApiClient.php'
text = api.read_text()
start = text.index('        $input = InputBuilder::build(', text.index('    protected function executeInputs('))
end = text.index('\n    }', start)
text = text[:start] + '''        $headerValues = $headers?->toArray() ?? [];
        if ($cookies !== null) {
            $headerValues = \\SDKGenerator\\Runtime\\Execution\\RequestParameters::withCookies(
                $headerValues, $cookies->toArray(), $spec->parameterContent['cookie'] ?? [],
            );
        }
        return $this->run($spec, InputBuilder::build(
            $spec, $path, null, $body === Omitted::Value ? null : $body, $body !== Omitted::Value,
            $query?->toArray() ?? [], $headerValues,
        ));''' + text[end:]
api.write_text(text)
builder = single / 'src/Execution/InputBuilder.php'
text = builder.read_text().replace('mixed $body, bool $bodyPresent): RequestInput', 'mixed $body, bool $bodyPresent, array $query = [], array $headers = []): RequestInput')
text = text.replace('        $query = [];\n        $headers = [];\n', '')
builder.write_text(text)

variants = [('legacy', current / 'src', 'legacy'), ('current', current / 'src', 'separate'),
            ('no-revalidation', fixed / 'src', 'separate'), ('single-input', single / 'src', 'separate')]
runs = int(os.environ.get('RUNS', '21'))
calls = int(os.environ.get('CALLS', '20000'))
rows = []
with (output / 'raw.jsonl').open('w') as stream:
    for trial in range(runs):
        order = variants[trial % len(variants):] + variants[:trial % len(variants)]
        for scenario in ['form', 'json', 'query-header-cookie']:
            for name, runtime_src, sdk_mode in order:
                command = ['php', '-d', 'opcache.enable_cli=0', str(Path(__file__).with_name('breakdown-entry.php')),
                           str(runtime_src), 'legacy' if sdk_mode == 'legacy' else 'ours', scenario,
                           str(sdk_root / sdk_mode), str(calls)]
                result = subprocess.run(command, text=True, capture_output=True, check=True)
                row = json.loads(result.stdout)
                row.update(variant=name, trial=trial + 1)
                rows.append(row)
                stream.write(json.dumps(row) + '\n')
                stream.flush()
        print(f'{trial + 1}/{runs} trials', flush=True)

lines = ['# Send-path cost breakdown', '', f'{runs} interleaved fresh-process trials; {calls} calls per sample; OPcache off.', '',
         'Legacy and current use unchanged runtime code. No-revalidation removes only the model validateLevel calls from executeInputs. Single-input additionally avoids creating and discarding an intermediate RequestInput.', '',
         '| Scenario | Legacy µs | Current µs | Without revalidation µs | One RequestInput µs |', '| --- | ---: | ---: | ---: | ---: |']
for scenario in ['form', 'json', 'query-header-cookie']:
    medians = [statistics.median(row['us_per_call'] for row in rows if row['variant'] == name and row['scenario'] == 'write/' + scenario) for name, _, _ in variants]
    lines.append('| ' + scenario + ' | ' + ' | '.join(f'{value:.3f}' for value in medians) + ' |')
(output / 'REPORT.md').write_text('\n'.join(lines) + '\n')
print('\n'.join(lines))
