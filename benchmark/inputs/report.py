#!/usr/bin/env python3
"""Summarize paired input-mode runs without mixing historical or cross-host times."""
import collections
import json
from pathlib import Path
import statistics
import sys

work, destination = map(Path, sys.argv[1:3])
destination.mkdir(parents=True, exist_ok=True)
manifest = json.loads((work / "input-audit/manifest.json").read_text())
rows = [json.loads(line) for line in (work / "input-audit/raw.jsonl").read_text().splitlines()]
for name in ("pokemon", "list", "stripe-plain", "stripe-opcache"):
    for line in (work / ("results-" + name + ".jsonl")).read_text().splitlines():
        row = json.loads(line)
        row["scenario"] = name if name.startswith("stripe") else "pokeapi/" + name
        rows.append(row)

groups = collections.defaultdict(list)
for row in rows:
    groups[(row["scenario"], row["tool"])].append(row)
stripe_runs = len(groups[("stripe-plain", "ours")])


def median(scenario, tool, metric):
    values = groups.get((scenario, tool), [])
    if not values:
        return None
    return statistics.median(row[metric] for row in values)


def change(a, b):
    return f"{(a / b - 1) * 100:+.1f}%" if b else "—"


def number(value, decimals=1):
    return "—" if value is None else f"{value:,.{decimals}f}"


lines = ["# Separate inputs by default: paired benchmark", "",
         "Candidate measurement, 2026-12-08. This compares default separate inputs (`ours`) with `--legacy-inputs` (`legacy`) from the same generator source and OpenAPI Generator 7.26.0 (`oag`).", "",
         f"Environment: {manifest['php']}; {manifest['platform']}; {manifest['cpu_count']} logical CPUs visible. Both our SDK modes use the same runtime revision `{manifest['runtime_head']}` and production dependencies. This isolates the input-mode change; it does not measure a runtime 2.0 → 2.1 upgrade.", "",
         "Every sample is a fresh PHP process. Tools alternate within each scenario on the same host; all HTTP responses are mocked and identical for the tools. Answers are checked. Cold OPcache runs use a file cache, populated by one unmeasured process per SDK. No other benchmark or test suite runs concurrently with the measured loops.", "",
         "## Warm calls", "",
         f"Median of {manifest['runs']} runs, microseconds per call, OPcache off. Positive change means default inputs took longer. Write scenarios use an in-memory transport and verify method, URL, headers and body on every call; public API scenarios include the Guzzle stack and response hydration. Compare modes within a row.", "",
         "| Scenario | Legacy µs | Default µs | Change | OpenAPI Generator µs | Default / OAG |", "| --- | ---: | ---: | ---: | ---: | ---: |"]
warm = sorted({scenario for scenario, mode in groups if any("us_per_call" in row for row in groups[(scenario, mode)])})
for scenario in warm:
    for mode in ("ours", "legacy", "oag"):
        samples = groups.get((scenario, mode), [])
        if samples:
            assert len(samples) == manifest['runs'], (scenario, mode, len(samples))
    old = median(scenario, "legacy", "us_per_call")
    new = median(scenario, "ours", "us_per_call")
    oag = median(scenario, "oag", "us_per_call")
    assert old is not None and new is not None, scenario
    lines.append(f"| {scenario} | {number(old)} | {number(new)} | {change(new, old)} | {number(oag)} | {number(new / oag, 2) + '×' if oag else '—'} |")

lines += ["", "## PHP peak memory", "", "Memory allocated by live PHP values (KiB), median of the same warm-call samples; this is not process RSS.", "",
          "| Scenario | Legacy KiB | Default KiB | Change | OAG KiB |", "| --- | ---: | ---: | ---: | ---: |"]
for scenario in warm:
    old = median(scenario, "legacy", "php_peak_kib")
    new = median(scenario, "ours", "php_peak_kib")
    oag = median(scenario, "oag", "php_peak_kib")
    lines.append(f"| {scenario} | {number(old, 0)} | {number(new, 0)} | {change(new, old)} | {number(oag, 0)} |")

lines += ["", "## Client plus first call", "",
          f"Median of {manifest['cold_runs']} fresh processes for accounts/orders and {stripe_runs} for Stripe, milliseconds. Includes client initialization and the first call; it does not include PHP process startup. Raw data also retains the first call alone and the second call.", "",
          "| Scenario | Legacy ms | Default ms | Change | OAG ms |", "| --- | ---: | ---: | ---: | ---: |"]
for scenario in sorted({s for s, _ in groups if s.endswith(("/plain", "/opcache")) or s.startswith("stripe-")}):
    values = {}
    for mode in ("legacy", "ours", "oag"):
        samples = groups[(scenario, mode)]
        assert len(samples) == (stripe_runs if scenario.startswith("stripe-") else manifest["cold_runs"]), (scenario, mode, len(samples))
        values[mode] = statistics.median(row["init_ms"] + row["first_ms"] for row in samples)
    lines.append(f"| {scenario} | {number(values['legacy'], 3)} | {number(values['ours'], 3)} | {change(values['ours'], values['legacy'])} | {number(values['oag'], 3)} |")

lines += ["", "## Generated size", "", "Exact source bytes converted to decimal MB; production PHP sources only. Installed size includes production dependencies and package files. Local runtime packages are built with `git archive` so development vendors, Git metadata and excluded test files do not inflate the totals.", "",
          "| API | Legacy PHP MB / files | Default PHP MB / files | PHP change | OAG PHP MB / files | Installed MB: legacy / default / OAG |", "| --- | ---: | ---: | ---: | ---: | ---: |"]
for api, modes in sorted(manifest["sizes"].items()):
    old, new, oag = [modes[m] for m in ("legacy", "ours", "oag")]
    sizes = " / ".join(f"{modes[m]['installed_bytes'] / 1e6:.2f}" for m in ("legacy", "ours", "oag"))
    lines.append(f"| {api} | {old['php_bytes'] / 1e6:.3f} / {old['php_files']} | {new['php_bytes'] / 1e6:.3f} / {new['php_files']} | {change(new['php_bytes'], old['php_bytes'])} | {oag['php_bytes'] / 1e6:.3f} / {oag['php_files']} | {sizes} |")

lines += ["", "## Scope and evidence", "",
          "- This is a candidate regression comparison on one host. Small timing differences can be noise; inspect the raw samples rather than treating decimal precision as certainty.",
          "- Legacy mode is generated from the same candidate and uses the same runtime. Historical measurements of older released runtimes remain separately dated in benchmark/README.md.",
          "- Fern was not regenerated or remeasured in this run; its historical figures are not used in the ratios above.",
          "- `raw.jsonl` contains every retained runtime sample. `manifest.json` pins environment, source revisions, contract/answer hashes and exact sizes. `generation.md` and `generation.csv` contain the separate generation CPU/RSS comparison on accounts/catalog, measured on a GitHub Actions runner, not the local runtime host. [Generation run](https://github.com/sdk-generator/sdk-generator/actions/runs/48048383699).", ""]
(destination / "REPORT.md").write_text("\n".join(lines))
(destination / "raw.jsonl").write_text("\n".join(json.dumps(row) for row in rows) + "\n")
(destination / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")
print(destination / "REPORT.md")
