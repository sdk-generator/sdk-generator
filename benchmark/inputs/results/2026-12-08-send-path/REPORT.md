# Request preparation after removing repeated model validation

Measured on 2026-12-08, PHP 8.4.27, OPcache CLI disabled. This is a causal follow-up to the [original benchmark](../2026-12-08/REPORT.md), whose raw samples are retained unchanged.

## Result

`ApiClient::executeInputs()` was calling `validateLevel('request')` on the body, query, header and cookie models on every request. The legacy execution paths do not do this. Models already check values during construction and property assignment. Repeating those checks at send time added work and changed the intended contract. The production correction removes those calls; validation in constructors and assignment hooks is preserved.

| Scenario | Legacy µs | Separate before fix µs | Separate after fix µs | Before vs legacy | After vs legacy |
| --- | ---: | ---: | ---: | ---: | ---: |
| form | 11.052 | 12.099 | 11.071 | +9.5% | +0.2% |
| json | 12.891 | 16.613 | 14.528 | +28.9% | +12.7% |
| query-header-cookie | 17.274 | 25.152 | 19.623 | +45.6% | +13.6% |

The remaining median difference is approximately 0.02 µs for form, 1.64 µs for JSON with query/headers, and 2.35 µs for query/headers/cookies. Source inspection identifies separate parameter extraction (`Param::toArray()` / `InputBuilder::operationFields()`) on each supplied group, instead of extracting one combined object. This explains additional work but is not a measured attribution of every remaining microsecond. The models are constructed **outside** the timed loop; creating more model objects is not the measured cause.

## Controlled alternatives

The four variants are interleaved in a rotating order, with 21 fresh-process samples per variant and scenario, 20,000 calls per sample (252 samples, 5,040,000 timed calls). Every call checks the exact URL, body bytes, content type, header and cookie values through the same in-memory transport. Reported times are medians, include these identical assertions and exclude network latency. There are also 200 warmup calls and one first call per sample.

- `legacy`: combined input signatures, unchanged runtime candidate.
- `current`: separate signatures, the same unchanged runtime candidate.
- `no-revalidation`: the same separate SDK with only the send-time `validateLevel()` calls removed from runtime execution.
- `single-input`: diagnostic copy of the corrected runtime that also avoids constructing an intermediate `RequestInput`. This alternative is **not** applied to production.

| Scenario | Corrected µs | Diagnostic single RequestInput µs |
| --- | ---: | ---: |
| form | 11.071 | 10.867 |
| json | 14.528 | 14.421 |
| query-header-cookie | 19.623 | 19.782 |

Avoiding the intermediate input did not improve all three scenarios consistently; the observed median changes are at most 0.21 µs. It is not part of this fix. Shared-host noise limits small differences; these medians are not a latency guarantee.

## Scope and reproducibility

This isolates the send path. Both generated SDKs use a shared Composer dependency loader and their own `Inputs` PSR-4 mapping. The PHP entry point selects the runtime source before it is loaded and verifies the selected `ApiClient` path. Cold-start, memory and generation fields retained in the raw rows are **not** used to update the original independently installed SDK measurements. OpenAPI Generator and real APIs are not remeasured in this diagnostic; their earlier results remain dated in the original report.

Use the generator at `a44724d5f6ef67b5512a324217afb209e019ddf6` or this PR, install its dependencies, and check out two runtime directories: unchanged candidate `14a8c74162a81e1dfb6da9df6a267e022de58bea`, and the corrected source from sdk-runtime PR #64. Source fingerprints are in `manifest.json`.

```bash
php bin/generate-sdk.php tests/fixtures/separate-inputs-openapi31.json build/input-costs/separate Inputs bench/separate
php bin/generate-sdk.php --legacy-inputs tests/fixtures/separate-inputs-openapi31.json build/input-costs/legacy Inputs bench/legacy
```

For this warm-only experiment, put the following `vendor/autoload.php` stub in **each** generated directory, replacing the generator path with its absolute checkout path (the directory's own `src` is resolved automatically):

```php
<?php
$loader = require '/absolute/generator/vendor/autoload.php';
$loader->addPsr4('Inputs\\', dirname(__DIR__) . '/src/', true);
return $loader;
```

```bash
RUNS=21 CALLS=20000 python3 benchmark/inputs/breakdown.py /path/runtime-before /path/runtime-fixed build/input-costs build/send-path-results
```

Run without concurrent tests, Xdebug or OPcache. The script creates the diagnostic single-input copy under the output directory and retains the raw rows and median table. Do not compare absolute timings from different hosts as if they were paired results.

## Regression coverage

`InputSendValidationTest` counts level-validation calls on body/query/header/cookie models, sends them twice with intervening modifications, checks updated wire values, and verifies invalid assignments still fail immediately. Runtime: 747 tests / 2,713 assertions and PHPStan max pass with the correction. Paired generator: 830 tests / 4,908 assertions and a standalone installed-SDK HTTP smoke pass with the corrected runtime. No version is published by this change.
