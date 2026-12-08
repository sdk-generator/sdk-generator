# Object-owned serialization: review and rerun

Measured 2026-12-08. Runtime execution source: `a61e4ae5ec26041377839d76cb692027f695fb77`; generator execution source: `1a48a203c2dbbed84cbcfab6f22daa7900c0d95e`. Subsequent changes in this update are documentation, benchmark portability/report wording and retained evidence. No public Model constructor redesign is included.

## Responsibilities

Model owns automatic rule checks at construction/assignment. DTO retains JSON hydration and request JSON output. FormBody, QueryParams, Headers and CookieParams own their output through the existing codecs. ApiClient delegates input and URL preparation to the existing builders. Headers exposes the string-valued PSR-7 map and a textual view; it is not converted to a block and parsed again. Shared schema DTOs retain their identity across form/multipart operations; the codecs receive operation context without adding form/multipart methods to DTO.

The review removes a discarded RequestInput, unused legacy class generation, combined-location extraction for single-location inputs, duplicated encoding metadata and repeated immutable media classification. It reproduces/fixes numeric wire names renumbered by array_merge, including security-header merging. Sending never calls model validation.

See [the runtime review](https://github.com/sdk-generator/sdk-runtime/blob/a61e4ae5ec26041377839d76cb692027f695fb77/docs/INPUT_PIPELINE_REVIEW.md) and [lifecycle, examples and constructor tradeoffs](../../../../docs/INPUT_LIFECYCLE.md). The lifecycle describes the existing empty-DTO/global-rule/native-array limitations: this change does not claim all intermediate object states are validated.

Validation: 751 runtime tests / 2,735 assertions, current and minimum PHPStan 2.0.0, real HTTP/32 MiB streaming checks; 831 paired generator tests / 4,913 assertions. The exact runtime source passed [package CI](https://github.com/sdk-generator/sdk-runtime/actions/runs/48070989874). Final generator CI repeats all 50 default fixture analyses, legacy HTTP/streaming coverage and standalone installed-package checks.

## Controlled warm-path experiment

21 rotating/interleaved fresh-process trials per variant/scenario, 20,000 timed calls per sample: 252 samples / 5,040,000 calls. OPcache off, no concurrent tests/builds. Models are constructed outside the timed loop; every call checks exact URL, body, content type, header and cookie values. All SDKs use the same dependency loader. Only runtime source and input mode differ; cold/memory fields here do not replace independent installed-SDK measurements.

| Scenario | Legacy before µs | Separate before µs | Owned serialization µs | Legacy current runtime µs |
| --- | ---: | ---: | ---: | ---: |
| form | 11.548 | 11.969 | 10.993 | 11.041 |
| json | 14.067 | 15.560 | 12.483 | 13.550 |
| query-header-cookie | 19.491 | 20.934 | 17.994 | 18.889 |

Before uses runtime c17c75c, already without send-time revalidation. After uses a61e4ae. The refactor changes preparation by -8.2%, -19.8% and -14.0% versus the previous separate path. Against legacy on the same current runtime: -0.4%, -7.9%, -4.7%. These are observations for these scenarios, not a general speed guarantee. See WARM.md, warm-raw.jsonl and warm-manifest.json.

## Full installed-SDK comparison

[PAIRED.md](PAIRED.md) retains 798 samples across 19 scenarios with independently installed production dependencies. Both modes use the same current runtime; OpenAPI Generator 7.26.0 is rerun. The earlier reports in `2026-12-08/` and `2026-12-08-send-path/` remain unchanged. Do not mix their absolute times with this run.

- Warm real API differences range from -11.1% to +3.4%. PokeAPI detail: 7.026 ms default vs 7.222 ms legacy (-2.7%).
- Source-file counts stay the same in all five APIs. Generated PHP changes by -0.0% to +5.0%; Stripe is +1.7%. Observed peak PHP memory differs by up to +2.3%.
- Accounts/orders client plus first call improves 2.2–5.8% in this run; Stripe with OPcache improves 4.5%.
- **Stripe without OPcache remains +7.9%** for client plus first call: 7.257 vs 6.724 ms (+0.533 ms). Nine-sample IQRs overlap: default 6.938–8.050 ms, legacy 6.590–7.820 ms. This remaining observation is retained, without attributing it to one cause without profiling.
- Independent installed write cases (7 trials × 10,000 calls): +2.1% form, -1.3% JSON, -1.5% query/header/cookie. They use production autoloaders, unlike the controlled common-loader experiment; report them separately.

Production code was identical while timing. After timing, complete git-archive a61e4ae packages were mirrored to include final docs/tests; only installed-package byte counts were recomputed. manifest.json records this. An environment restart interrupted the first eight warm samples: the incomplete attempt was discarded and the whole 21-trial series rerun. No partial series is retained. The full installed-SDK and generation runs completed without that interruption.

## Generation

[generation.md](generation.md), generation.csv and generation-manifest.json retain 18 local samples on accounts/catalog: three per API/tool. Medians: accounts 0.42 s default / 0.37 s legacy; catalog 0.37 / 0.45 s; PHP generator RSS 38.1 MiB for both modes. This small sample cannot establish a general speed gain from removing unused class rendering. This is a local run, not the older Actions run. TIME_BIN can select GNU time when it is outside /usr/bin/time.

## Repeat

Follow benchmark/README.md for full preparation/measurement, using the runtime git archive and generator source above. For the warm experiment, generate both Inputs SDK modes at the before revision and a default Inputs SDK at the after revision. Use the same Composer loader in all SDK stubs, as in the earlier send-path report, then:

```bash
RUNS=21 CALLS=20000 python3 benchmark/inputs/serialization.py /path/runtime-c17 /path/runtime-a61 /path/before-sdks /path/after-sdk /path/output
```

No VERSION change or publication is included.

## Follow-up: historical Stripe startup

[The focused startup investigation](../2026-12-08-stripe-startup/REPORT.md) retains 63 additional samples comparing runtime 2.0.0 and current on the same current legacy SDK. It does not reproduce the apparent historical OPcache slowdown; overlapping IQRs also prevent claiming a reliable improvement. This is separate from the complete measurements above and does not replace them. The investigation documents the narrower runtime-only comparison and a post-timing mutation of the old cache artifacts, which prevents inferring original cache coverage from those surviving directories.
