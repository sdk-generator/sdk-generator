# Separate inputs by default: paired benchmark

Candidate measurement, 2026-12-08. This compares default separate inputs (`ours`) with `--legacy-inputs` (`legacy`) from the same generator source and OpenAPI Generator 7.26.0 (`oag`).

Environment: PHP 8.4.27 (cli) (built: Oct 21 2026 07:53:46) (NTS); Linux-6.18.64-x86_64-with-glibc2.41; 9 logical CPUs visible. Both our SDK modes use the same runtime revision `a61e4ae5ec26041377839d76cb692027f695fb77` and production dependencies. This isolates the input-mode change; it does not measure a runtime 2.0 → 2.1 upgrade.

Every sample is a fresh PHP process. Tools alternate within each scenario on the same host; all HTTP responses are mocked and identical for the tools. Answers are checked. Cold OPcache runs use a file cache, populated by one unmeasured process per SDK. No other benchmark or test suite runs concurrently with the measured loops.

## Warm calls

Median of 7 runs, microseconds per call, OPcache off. Positive change means default inputs took longer. Write scenarios use an in-memory transport and verify method, URL, headers and body on every call; public API scenarios include the Guzzle stack and response hydration. Compare modes within a row.

| Scenario | Legacy µs | Default µs | Change | OpenAPI Generator µs | Default / OAG |
| --- | ---: | ---: | ---: | ---: | ---: |
| accounts-openapi30/warm | 39.6 | 39.7 | +0.3% | 37.8 | 1.05× |
| casafari/location | 66.0 | 63.1 | -4.4% | 68.6 | 0.92× |
| casafari/types | 193.0 | 199.5 | +3.4% | 267.9 | 0.74× |
| metno/compact | 1,123.9 | 1,107.8 | -1.4% | 3,229.9 | 0.34× |
| metno/complete | 1,289.6 | 1,265.0 | -1.9% | 3,523.9 | 0.36× |
| orders-openapi30/warm | 50.6 | 51.8 | +2.4% | 67.8 | 0.76× |
| pokeapi/list | 69.5 | 61.8 | -11.1% | 94.4 | 0.65× |
| pokeapi/pokemon | 7,222.1 | 7,025.6 | -2.7% | 16,118.3 | 0.44× |
| wikimedia/article | 136.7 | 128.8 | -5.8% | 249.3 | 0.52× |
| wikimedia/top | 1,796.8 | 1,782.5 | -0.8% | 3,316.9 | 0.54× |
| write/form | 10.5 | 10.8 | +2.1% | — | — |
| write/json | 12.7 | 12.5 | -1.3% | — | — |
| write/query-header-cookie | 16.8 | 16.5 | -1.5% | — | — |

## PHP peak memory

Memory allocated by live PHP values (KiB), median of the same warm-call samples; this is not process RSS.

| Scenario | Legacy KiB | Default KiB | Change | OAG KiB |
| --- | ---: | ---: | ---: | ---: |
| accounts-openapi30/warm | 2,246 | 2,247 | +0.1% | 2,029 |
| casafari/location | 2,523 | 2,580 | +2.3% | 5,398 |
| casafari/types | 2,483 | 2,504 | +0.8% | 2,428 |
| metno/compact | 3,859 | 3,877 | +0.5% | 5,702 |
| metno/complete | 3,944 | 3,966 | +0.6% | 5,705 |
| orders-openapi30/warm | 2,240 | 2,241 | +0.1% | 1,987 |
| pokeapi/list | 2,405 | 2,422 | +0.7% | 4,591 |
| pokeapi/pokemon | 9,778 | 9,779 | +0.0% | 14,432 |
| wikimedia/article | 2,403 | 2,404 | +0.0% | 2,285 |
| wikimedia/top | 3,847 | 3,849 | +0.1% | 4,381 |
| write/form | 1,375 | 1,374 | -0.1% | — |
| write/json | 1,485 | 1,497 | +0.8% | — |
| write/query-header-cookie | 1,559 | 1,588 | +1.9% | — |

## Client plus first call

Median of 41 fresh processes for accounts/orders and 9 for Stripe, milliseconds. Includes client initialization and the first call; it does not include PHP process startup. Raw data also retains the first call alone and the second call.

| Scenario | Legacy ms | Default ms | Change | OAG ms |
| --- | ---: | ---: | ---: | ---: |
| accounts-openapi30/opcache | 2.097 | 2.045 | -2.5% | 1.543 |
| accounts-openapi30/plain | 6.150 | 6.014 | -2.2% | 4.859 |
| orders-openapi30/opcache | 2.058 | 1.938 | -5.8% | 1.501 |
| orders-openapi30/plain | 5.924 | 5.701 | -3.8% | 4.444 |
| stripe-opcache | 2.382 | 2.276 | -4.5% | 13.719 |
| stripe-plain | 6.724 | 7.257 | +7.9% | 139.829 |

## Generated size

Exact source bytes converted to decimal MB; production PHP sources only. Installed size includes production dependencies and package files. Local runtime packages are built with `git archive` so development vendors, Git metadata and excluded test files do not inflate the totals.

| API | Legacy PHP MB / files | Default PHP MB / files | PHP change | OAG PHP MB / files | Installed MB: legacy / default / OAG |
| --- | ---: | ---: | ---: | ---: | ---: |
| casafari | 1.143 / 928 | 1.151 / 928 | +0.7% | 4.744 / 218 | 3.88 / 3.89 / 6.26 |
| metno | 0.058 / 56 | 0.061 / 56 | +5.0% | 0.386 / 23 | 2.79 / 2.80 / 1.86 |
| pokeapi | 0.911 / 788 | 0.941 / 788 | +3.3% | 5.149 / 301 | 3.65 / 3.68 / 6.67 |
| stripe | 13.577 / 13564 | 13.807 / 13564 | +1.7% | 66.836 / 3005 | 16.31 / 16.54 / 68.81 |
| wikimedia | 0.263 / 308 | 0.263 / 308 | -0.0% | 1.819 / 100 | 3.00 / 3.00 / 3.32 |

## Scope and evidence

- This is a candidate regression comparison on one host. Small timing differences can be noise; inspect the raw samples rather than treating decimal precision as certainty.
- Legacy mode is generated from the same candidate and uses the same runtime. Historical measurements of older released runtimes remain separately dated in benchmark/README.md.
- Fern was not regenerated or remeasured in this run; its historical figures are not used in the ratios above.
- `raw.jsonl` contains every retained runtime sample. `manifest.json` pins environment, source revisions, contract/answer hashes and exact sizes. `generation.md` and `generation.csv` contain the separate generation CPU/RSS comparison on accounts/catalog, with its own environment recorded alongside those files.
