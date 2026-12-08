# Stripe startup investigation

Measured 2026-12-08. The focused control does **not reproduce the historical startup slowdown**. It does not establish a general improvement over the complete 2.0.0 release either. No runtime or generator product code was changed during this investigation.

## Why the historical comparison was suspicious

The earlier retained Stripe OPcache samples used generator 1.19/runtime 1.16, not the complete 2.0.0 release. Comparing their median client construction plus first call with the current separate SDK gives 1.876 → 2.276 ms (+21.3%). These are different runs, SDKs and environments, so this is an observation to investigate rather than an isolated regression estimate.

Medians of individual phases from those existing runs:

| SDK/run | Client init ms | First call ms | Second call ms | Loaded files |
| --- | ---: | ---: | ---: | ---: |
| Historical SDK Generator | 0.329 | 1.571 | 0.141 | 72 |
| Current separate | 0.412 | 1.864 | 0.120 | 75 |
| Current legacy | 0.505 | 1.914 | 0.147 | 74 |
| Historical OpenAPI Generator | 15.130 | 1.285 | 0.120 | 49 |
| Current OpenAPI Generator | 12.127 | 1.619 | 0.129 | 50 |

The median of a sum need not equal the sum of phase medians. Historical evidence is in `benchmark/competitors/results/results-stripe-opcache.jsonl`; current evidence is in [the complete installed-SDK run](../2026-12-08-owned-serialization/REPORT.md).

OpenAPI Generator's initialization improved about 20% while its first call worsened about 26%. Its total startup therefore cannot act as one correction factor for different environments: normalizing by that total amplifies the apparent SDK Generator regression without isolating its cause. SDK Generator's second call did not show the same historical slowdown.

## Focused runtime control

PHP 8.4.27, identical production dependencies, the same current legacy Stripe SDK for both runtime versions, and the current separate Stripe SDK as a third variant. Only the runtime PSR-4 source is overridden before the helper timer; a pre-existing runtime class map causes an error. Composer is loaded before timing in all three variants. This control compares client construction plus first call, not full process startup or Composer loading.

Each variant has a fresh dedicated OPcache file-cache directory, two warmup processes, then 21 rotating/interleaved fresh-process trials. No concurrent builds/tests; all 63 samples are retained, including the 9.532 ms old-runtime outlier. The helper uses a canned HTTP response and checks the hydrated email on every trial. This measures local SDK overhead, not Stripe network latency.

| Runtime | Generated SDK | Median init + first ms | IQR ms |
| --- | --- | ---: | ---: |
| 2.0.0 | Current legacy | 2.420 | 2.127–2.698 |
| Current | Same current legacy | 2.213 | 2.128–2.675 |
| Current | Current separate | 2.263 | 2.149–2.423 |

The observed medians are -8.6% for the runtime change on the same legacy SDK and +2.3% for separate versus legacy on the current runtime. **The IQRs overlap substantially; neither percentage establishes a reliable speed improvement or slowdown.** The earlier +21.3% cannot be directly attributed to the runtime changes from this evidence. Cross-run variation and SDK/environment differences remain possible contributors, rather than a proven root cause.

This is not a full generator-2.0.0/runtime-2.0.0 versus current release comparison: the generated legacy SDK remains current. Exact source commits, source hashes and dependency versions are in [manifest.json](manifest.json); all timings are in [raw.jsonl](raw.jsonl).

## What actually loads

A separate untimed included-files probe recorded [loaded-files.json](loaded-files.json). With the same current legacy SDK, the runtime change adds `Model.php`; separate mode also loads `Omitted.php`.

| Variant | Runtime files loaded | Runtime PHP source bytes loaded |
| --- | ---: | ---: |
| Runtime 2.0.0 + current legacy SDK | 27 | 160,657 |
| Current runtime + same legacy SDK | 28 | 163,615 |
| Current runtime + separate SDK | 29 | 163,784 |

`FormBody`, `QueryParams`, `Headers`, `CookieParams` and `Param` are not loaded by this GET, which supplies no input groups. Their object serialization cannot explain this particular result. The extra source bytes describe the loading footprint, not measured execution cost; removing Model's required validation role is not justified by these data. Hydration and the remaining request pipeline still execute.

The diagnostic wrapper adds one included file to the unwrapped benchmark; compare counts within each experiment. Runtime-file totals above exclude vendor, generated SDK and diagnostic files.

## OPcache scope and artifact limitation

The helpers set `opcache.enable_cli=1` and `opcache.file_cache_only=1`: each fresh CLI process reads a disk bytecode cache. This is not a measurement of a long-lived PHP-FPM worker with shared-memory OPcache. PHP documents these modes in [OPcache configuration](https://www.php.net/manual/en/opcache.configuration.php); [opcache_get_status](https://www.php.net/manual/en/function.opcache-get-status.php) does not report the file cache.

An initial inspection found missing runtime bytecode in the old retained cache directories. That was a false lead: **after the original timing**, package-archive postprocessing used a recursive `**/vendor/sdk-generator/sdk-runtime` match that also matched six encoded OPcache directory paths and replaced their contents. The timing samples are unchanged, but those surviving directories no longer prove cache coverage when the original run was measured. Do not attribute the original slowdown to incomplete warming on that basis. Installed-size recalculation used explicit SDK roots and is unaffected.

A fresh untimed cache probe contained bytecode for all 29 runtime files and 75 of 76 included files; the newly written diagnostic PHP file was the exception, consistent with the default two-second `opcache.file_update_protection`. No incomplete-cache diagnosis is established for the original timing.

## Reproduce the focused control

Use the current generated Stripe SDKs with production dependencies and export runtime 2.0.0's `src` without changing those SDKs. Source revisions are retained in the manifest. The entry wrapper is [stripe-startup-control.php](../../stripe-startup-control.php); [stripe-startup-control.py](../../stripe-startup-control.py) orchestrates the same variant ordering and flags and refuses a nonempty output directory. Its wrapper is byte-identical to the executed measurement entry. The Python orchestrator was packaged after the measurement; the original 63 samples were not rerun or replaced.

```bash
python3 benchmark/inputs/stripe-startup-control.py \
  /path/runtime-2.0/src /path/current-runtime/src \
  /path/stripe/legacy /path/stripe/ours /path/new-empty-output --runs 21
```

There is no product optimization justified by this diagnosis. A full historical release comparison would require holding the generated SDK, dependencies, PHP build and cache mode under control as well.
