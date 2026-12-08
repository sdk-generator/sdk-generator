# PHP SDK generator benchmark - generation baseline

OpenAPI Generator 7.26.0 pinned, PHP target with modern=true and library=guzzle, no custom templates.
Identical OpenAPI 3.0 JSON file for each API; Accounts and Catalog are two synthetic APIs.
Three fresh-process runs per tool/API on the same host; tool order alternates.
ours uses the default separate inputs; legacy uses --legacy-inputs from the same generator checkout.
Time includes CLI startup and code emission; RSS is generator-process memory, not runtime.

| API | Generator | Wall s median | Peak RSS MiB | PHP files | PHP KiB | PHP LOC | Full generated KiB | Composer direct deps excluding PHP |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| accounts | ours | 0.420 | 38.1 | 12 | 7.5 | 271 | 7.8 | 1 |
| accounts | legacy | 0.370 | 38.1 | 12 | 7.2 | 265 | 7.6 | 1 |
| accounts | openapi | 1.390 | 172.6 | 10 | 114.8 | 4238 | 123.4 | 5 |
| catalog | ours | 0.370 | 38.1 | 12 | 8.0 | 285 | 8.4 | 1 |
| catalog | legacy | 0.450 | 38.1 | 12 | 7.8 | 279 | 8.1 | 1 |
| catalog | openapi | 1.470 | 170.9 | 10 | 117.4 | 4339 | 125.9 | 5 |

## Important limitations

- These measurements are for the generators, NOT execution of the generated SDKs.
- PHP size/LOC counts production sources only under src/ or lib/, excluding generated tests and docs. Full size excludes installed vendor dependencies.
- Generated SDKs share the runtime HTTP stack; smaller emitted sources do not establish feature parity with another generator.
- Composer direct deps are counts in composer.json, NOT installed total dependency sizes.
- Three medians on a hosted/shared runner are initial observations, not precise performance guarantees.
- Runtime benchmarks must install both produced SDKs, exercise equivalent operations and payloads, and measure loaded PHP memory and throughput.
- Usability must measure steps/config/custom glue/diagnostics and document genuine capabilities, not an arbitrary score.

## Evidence

This benchmark bundle contains raw.csv, per-run timing/logs, and full generated source trees for both generators and APIs.
