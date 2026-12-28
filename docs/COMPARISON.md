# Measured results

## Regeneration with Generator 6

On 28 December 2026, the [25 selected contracts](CAPABILITIES.md#contracts-used-for-the-25-package-comparison) produced 3,989 operations, 19,148 DTO and collection files and 2,876 enum files. The [operation inventory](OPERATION_COVERAGE.md) describes the coverage of these inputs and the known gaps.

SDK Generator 6.0.0 took a median of **7.521 seconds** to build the 25 packages in sequence across five local passes (7.149 to 8.492 seconds). Each pass started 25 PHP 8.5.13 CLI processes with OPcache and JIT disabled. The timed interval includes PHP startup, parsing, generation and syntax checks. It excludes staging the inputs, installing dependencies, verifying the output and calling APIs.

All five passes produced identical output for each SDK. The packages contained 27,607 PHP files and took 16.67 MB in total including generated READMEs and Composer manifests. Median CPU time per pass was 7.479 seconds. The highest peak resident memory for a single generator process was 151,664 KiB on Infobip. The [report and per-package samples](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/generation/sdk6/results/2026-12-28/REPORT.md) describe the hardware and inputs. Comparisons with earlier measurement protocols cannot establish a speed change.

We checked 315 contract variants, including 237 individual operation removals. Each input was also tested with its paths reversed and split into complementary halves. Retained DTOs, collections and enums kept their file paths and contents in the tested variants. For example, removing `GET /callrouting/1/recordings` from Infobip left `DTOs\RecordingMetadata\CallRecording` in place.

This checks name stability when removing operations from those contracts. [Migrating an existing SDK](MIGRATING.md) can still require import changes. Changing a schema or its owner may also change the public PHP type. See the [regression tests](../tests/StableNamesTest.php) and the [local source check](CAPABILITIES.md#verify-the-local-sdks).

## Performance of Generator 4 and Generator 5

The timing, memory and package size figures below apply to the December 23 builds. They predate Generator 6.

The [23 December 2026 report](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/generation/sdk5/results/2026-12-23/REPORT.md) records the source fingerprints, contracts, environment and raw samples. The two sides use Generator 4.0.0 with Runtime 3.0.0 and the Generator 5.0.0 release code with Runtime 4.0.0, SDK Client 0.2.0 and Typed Array 2.0.0.

### Package output

We regenerated 25 packages twice. All 3,984 existing method and path pairs were present. Four image uploads and a form POST in commercetools brought the total to 3,989. The files occupied **18,199,279 bytes** across the packages, down from 43,159,092 bytes. These figures include package metadata and exclude installed dependencies. The PHP file count went from 28,064 to 26,889. Some individual SDKs grew in file count, including Casafari.

Matching hashes check deterministic output for a fixed input. A separate [eLife comparison](https://github.com/sdk-generator/elife-sdk/pull/6) removed Recommendations from the RAML file. Generator 5 removed 11 files. All 781 remaining files were byte-identical. The [automated test](../tests/StableNamesTest.php) uses a small self-contained version of that case.

### Generation

Medians from six paired CLI runs per contract with OPcache disabled. Wall time includes process startup and the old generator's formatter. CPU is process time at 10 ms resolution. Peak RSS includes the process and its libraries.

| Contract | Wall time, 4 → 5 | CPU, 4 → 5 | Peak RSS, 4 → 5 |
| --- | ---: | ---: | ---: |
| Frankfurter | 200.8 → 31.8 ms | 185 → 20 ms | 42.4 → 30.8 MiB |
| Casafari | 2,891.0 → 69.7 ms | 2,875 → 55 ms | 49.5 → 36.8 MiB |
| eLife | 4,698.7 → 191.4 ms | 4,630 → 170 ms | 58.3 → 53.2 MiB |

A separate [comparison with OpenAPI Generator 7.26.0](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/generation/sdk5/results/2026-12-23/REPORT.md#openapi-generator-7260) timed three processes per tool and fixture. Accounts took 0.02 s with SDK Generator and 1.44 s with OpenAPI Generator. Catalog took 0.02 s and 1.43 s. At 0.01 s clock resolution, startup of PHP and Java matters substantially on these small inputs. This test measures generation only.

### One generated operation

The generated Frankfurter GET used the same in-memory response for 48 paired samples. With OPcache on, median cold time including autoload fell from **215.75 to 188.02 µs**. Warm calls went from **25.92 to 11.86 µs** per call, or **24.71 to 11.90 µs** when alternating two accounts. The incremental PHP peak for a warm 128-call batch with one account fell from 16.98 to 14.95 KiB.

The call comparison includes changes in the generated code and its dependencies. It excludes network latency. The [full results](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/generation/sdk5/results/2026-12-23/REPORT.md#generated-frankfurter-get) also show runs without OPcache. These selected checks do not exercise all endpoints against live services.
