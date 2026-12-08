# Separate inputs by default: paired benchmark

Candidate measurement, 2026-12-08. This compares default separate inputs (`ours`) with `--legacy-inputs` (`legacy`) from the same generator source and OpenAPI Generator 7.26.0 (`oag`).

Environment: PHP 8.4.27 (cli) (built: Oct 21 2026 07:53:46) (NTS); Linux-6.18.64-x86_64-with-glibc2.41; 9 logical CPUs visible. Both our SDK modes use the same runtime revision `01feeb1e984d455b79b58a1b575ad6b60c16abee` and production dependencies. This isolates the input-mode change; it does not measure a runtime 2.0 → 2.1 upgrade.

Every sample is a fresh PHP process. Tools alternate within each scenario on the same host; all HTTP responses are mocked and identical for the tools. Answers are checked. Cold OPcache runs use a file cache, populated by one unmeasured process per SDK. No other benchmark or test suite runs concurrently with the measured loops.

## Warm calls

Median of 7 runs, microseconds per call, OPcache off. Positive change means default inputs took longer. Write scenarios use an in-memory transport and verify method, URL, headers and body on every call; public API scenarios include the Guzzle stack and response hydration. Compare modes within a row.

| Scenario | Legacy µs | Default µs | Change | OpenAPI Generator µs | Default / OAG |
| --- | ---: | ---: | ---: | ---: | ---: |
| accounts-openapi30/warm | 39.2 | 39.8 | +1.6% | 38.0 | 1.05× |
| casafari/location | 73.3 | 75.6 | +3.1% | 70.4 | 1.07× |
| casafari/types | 183.3 | 200.3 | +9.3% | 263.1 | 0.76× |
| metno/compact | 1,079.6 | 1,040.2 | -3.6% | 3,126.9 | 0.33× |
| metno/complete | 1,235.2 | 1,222.5 | -1.0% | 3,506.8 | 0.35× |
| orders-openapi30/warm | 44.2 | 48.8 | +10.5% | 61.7 | 0.79× |
| pokeapi/list | 65.6 | 61.2 | -6.7% | 90.3 | 0.68× |
| pokeapi/pokemon | 6,667.9 | 6,661.3 | -0.1% | 13,529.2 | 0.49× |
| wikimedia/article | 125.5 | 133.6 | +6.5% | 272.3 | 0.49× |
| wikimedia/top | 1,677.6 | 1,766.3 | +5.3% | 3,281.8 | 0.54× |
| write/form | 11.0 | 12.3 | +12.0% | — | — |
| write/json | 13.5 | 16.7 | +23.5% | — | — |
| write/query-header-cookie | 17.5 | 27.3 | +55.6% | — | — |

## PHP peak memory

Memory allocated by live PHP values (KiB), median of the same warm-call samples; this is not process RSS.

| Scenario | Legacy KiB | Default KiB | Change | OAG KiB |
| --- | ---: | ---: | ---: | ---: |
| accounts-openapi30/warm | 2,230 | 2,231 | +0.1% | 2,018 |
| casafari/location | 2,507 | 2,561 | +2.2% | 5,387 |
| casafari/types | 2,468 | 2,486 | +0.7% | 2,417 |
| metno/compact | 3,763 | 3,777 | +0.4% | 5,589 |
| metno/complete | 3,918 | 3,938 | +0.5% | 5,704 |
| orders-openapi30/warm | 2,224 | 2,225 | +0.1% | 1,976 |
| pokeapi/list | 2,392 | 2,406 | +0.6% | 4,585 |
| pokeapi/pokemon | 9,725 | 9,726 | +0.0% | 14,422 |
| wikimedia/article | 2,370 | 2,387 | +0.7% | 2,274 |
| wikimedia/top | 3,830 | 3,831 | +0.0% | 4,370 |
| write/form | 1,365 | 1,365 | -0.0% | — |
| write/json | 1,460 | 1,475 | +1.0% | — |
| write/query-header-cookie | 1,524 | 1,542 | +1.2% | — |

## Client plus first call

Median of 41 fresh processes for accounts/orders and 9 for Stripe, milliseconds. Includes client initialization and the first call; it does not include PHP process startup. Raw data also retains the first call alone and the second call.

| Scenario | Legacy ms | Default ms | Change | OAG ms |
| --- | ---: | ---: | ---: | ---: |
| accounts-openapi30/opcache | 2.142 | 2.030 | -5.2% | 1.543 |
| accounts-openapi30/plain | 6.061 | 6.250 | +3.1% | 4.896 |
| orders-openapi30/opcache | 1.970 | 1.889 | -4.1% | 1.465 |
| orders-openapi30/plain | 5.995 | 6.134 | +2.3% | 4.901 |
| stripe-opcache | 2.191 | 2.182 | -0.4% | 18.706 |
| stripe-plain | 6.862 | 7.091 | +3.3% | 295.635 |

## Generated size

Exact source bytes converted to decimal MB; production PHP sources only. Installed size includes production dependencies and package files. Local runtime packages are built with `git archive` so development vendors, Git metadata and excluded test files do not inflate the totals.

| API | Legacy PHP MB / files | Default PHP MB / files | PHP change | OAG PHP MB / files | Installed MB: legacy / default / OAG |
| --- | ---: | ---: | ---: | ---: | ---: |
| casafari | 1.143 / 928 | 1.151 / 928 | +0.7% | 4.744 / 218 | 3.86 / 3.87 / 6.26 |
| metno | 0.058 / 56 | 0.061 / 56 | +5.5% | 0.386 / 23 | 2.78 / 2.78 / 1.86 |
| pokeapi | 0.911 / 788 | 0.943 / 788 | +3.6% | 5.149 / 301 | 3.63 / 3.66 / 6.67 |
| stripe | 13.577 / 13564 | 13.910 / 13564 | +2.5% | 66.836 / 3005 | 16.30 / 16.63 / 68.81 |
| wikimedia | 0.263 / 308 | 0.263 / 308 | -0.0% | 1.819 / 100 | 2.98 / 2.98 / 3.32 |

## Scope and evidence

- This is a candidate regression comparison on one host. Small timing differences can be noise; inspect the raw samples rather than treating decimal precision as certainty.
- Legacy mode is generated from the same candidate and uses the same runtime. Historical measurements of older released runtimes remain separately dated in benchmark/README.md.
- Fern was not regenerated or remeasured in this run; its historical figures are not used in the ratios above.
- `raw.jsonl` contains every retained runtime sample. `manifest.json` pins environment, source revisions, contract/answer hashes and exact sizes. `generation.md` and `generation.csv` contain the separate generation CPU/RSS comparison on accounts/catalog, measured on a GitHub Actions runner, not the local runtime host. [Generation run](https://github.com/sdk-generator/sdk-generator/actions/runs/48048383699).
