# SDK Generator

[![PHP package CI](https://github.com/sdk-generator/sdk-generator/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sdk-generator/sdk-generator/actions/workflows/ci.yml)
[![MIT license](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Turn an OpenAPI, Swagger or RAML file, a Postman collection, or a browser's HAR capture into a typed PHP SDK you can install with Composer.

```bash
php bin/generate-sdk.php api.json build/acme-sdk 'Acme\Sdk' acme/sdk
```

You get a Composer package with typed models, backed enums, typed collections and one method per operation. Your application then calls the API like this:

```php
$user = Users::getById(88);

$body = new NewUser();
$body->name = 'Grace';
$created = Users::post($body);
```

**[Everything it can do](docs/CAPABILITIES.md)**: inputs, generated code, validation, HTTP, authentication, benchmarks and the 20 SDKs made with it, on one page.

## Who it is for

PHP developers who consume a REST API and want a client that is typed, validated and cheap to maintain: when the contract changes, you regenerate. The API may publish an OpenAPI, Swagger or RAML contract, share a Postman collection, or publish nothing at all: then you record its traffic as a HAR in the browser and generate from that, or write the client by hand on the [runtime](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/writing-an-sdk-by-hand.md).

The goal is **full OpenAPI coverage**, and it is not there yet: today it covers the subset described in [supported scope](docs/SUPPORTED_SCOPE.md), and what is still missing is listed in the [roadmap](pendientes.md). What it does not support is rejected with a clear message instead of being silently ignored.

## How it fits together

| Piece | Role |
| --- | --- |
| **sdk-generator** (this repository) | Build-time tool. Reads the contract and writes the SDK. Not needed when the SDK runs. |
| [**sdk-runtime**](https://github.com/sdk-generator/sdk-runtime) | Shared engine every generated SDK requires: HTTP (Guzzle/PSR-18), authentication, hydration, validation, errors, retries. Written and tested once. |
| **Your generated SDK** | Only what is specific to the API: models, operations, names. |

Because the engine is shared, a generated SDK is small and a fix in the runtime reaches every SDK with a `composer update`.

Real examples: 20 SDKs published from real APIs, from [frankfurter-sdk](https://github.com/sdk-generator/frankfurter-sdk) (5 operations) to [stripe-sdk](https://github.com/sdk-generator/stripe-sdk) (612) and [infobip-sdk](https://github.com/sdk-generator/infobip-sdk) (1,004). The full list is in [Everything it can do](docs/CAPABILITIES.md#9-proven-on-real-apis).

## Requirements

PHP 8.4 or newer, Composer 2.2 or newer. Generated SDKs require PHP 8.4 and `sdk-generator/sdk-runtime` `^2.0.0`.

Namespaces since 2.0.0: the generator is `SDKGenerator\Generator` and the code it writes extends `SDKGenerator\Runtime`. Versions 1.x used `Dmorenof\SdkGenerator` and `Dmorenof\SdkRuntime`; to upgrade, regenerate your SDKs (see the [CHANGELOG](CHANGELOG.md) and the runtime's [migration guide](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/MIGRATING.md)).

```bash
composer require --dev sdk-generator/sdk-generator
```

## Quick start

```bash
composer install
php bin/generate-sdk.php \
    tests/fixtures/accounts-openapi31.json \
    build/accounts-sdk \
    'Example\AccountsSdk' \
    example/accounts-sdk
cd build/accounts-sdk && composer install
```

Arguments: the specification (JSON, or YAML with `.yaml`/`.yml`, a RAML 1.0/0.8 document, a Postman collection v2.1 exported as JSON, or an HTTP Archive `.har`), an output directory (empty or absent), the PHP root namespace and the Composer package name.

Using the generated SDK:

```php
use Example\AccountsSdk\{Configuration, ExampleAccountsSDK, Users};
use Example\AccountsSdk\DTOs\NewUser;

$config = new Configuration();
$config->baseUrl = 'https://api.example.com/v1';
ExampleAccountsSDK::configure($config);

$user = Users::getById(88);
$body = new NewUser();
$body->name = 'Grace';
$created = Users::post($body);
```

Static route classes (`Users::...`) mirror the URL structure and share one configuration. For several independent connections use `Client::connect($config)` and `$client->resource(Users::class)`. Endpoints above exist in the example Accounts specification; yours come from your contract.

Body, query, header and cookie arguments are [separate by default](docs/SEPARATE_INPUTS.md) (runtime `^2.1.0`). Referenced schemas keep their DTO path and are reused across operations: `Users::post($body)` sends that DTO as the body. Query and header objects are separate arguments and can be omitted when their contract parameters are optional. The guide explains [where each object is generated](docs/SEPARATE_INPUTS.md#where-generated-objects-live) and [when query and headers are required](docs/SEPARATE_INPUTS.md#when-query-and-headers-can-be-omitted).

## Options

| Option | Effect |
| --- | --- |
| `--strict` | Refuse anything the generator cannot execute, **and every defect it would otherwise repair** (see below). |
| `--skip-unsupported` | Leave out, and list, the operations the generator cannot execute (for example a response that is an image), instead of refusing the whole API. |
| `--server=https://host` | The server of a document that does not name one (Swagger without `host`, OpenAPI without `servers`). |
| `--postman-environment=env.json` | Resolve the variables of a Postman collection (or a HAR) with an exported Postman environment. |
| `--validate-formats` | Assert declared formats (`date-time`, `uuid`, …). |
| `--inspect` / `--dry-run` | Report what would be generated without writing files. See [contract inspection](docs/CONTRACT_INSPECTION.md). |

| `--resolve-local-references`, `--reference-root=DIR` | Follow `$ref` to local files. See [file references](docs/FILE_REFERENCES.md). |

## Defective documents

Published contracts often break the specification in ways that have one obvious reading: a path placeholder with no declared parameter, a `type: string` beside a `oneOf` of objects, a multipart body that is a single binary string. Without `--strict` the generator mends what it can **without guessing**, generates the SDK and reports each repair as a `repaired_defect` diagnostic (printed on generation, listed by `--inspect`). With `--strict` the same document is refused. The repairs are listed in the [CHANGELOG](CHANGELOG.md) (1.15.0). A defect with no obvious reading is still an error.

## Validation, in short

Every property that has rules gets a PHP 8.4 `set` hook in the generated model, so a value is checked where it enters the model, once: when you assign it or when you build the model from JSON. The parameter classes of an operation (query, path, header, cookie) get the same hooks. **A call only serializes, and an answer is trusted**: nothing is validated when a request is sent or when an answer is read (only PHP's own type errors refuse a value, wrapped in `InvalidResponseException`). `json_encode($model)` only serializes. `$model->validate()` checks everything on demand. Two limits of PHP 8.4 hooks: a property with a hook cannot be unset, and native array properties get no hook (a hooked property cannot be edited in place), so lists with rules are checked when the model is built and by typed collections. PHP has no 32-bit integer, so the range of `int32` is always asserted; other formats only with `--validate-formats`. Details: the runtime's [validation guide](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/validation.md).

## What is supported

- Swagger 2.0, OpenAPI 3.0.x, 3.1.x and 3.2.x (read as 3.1), in JSON or YAML.
- Postman collections v2.1 (and v2.0): read as the OpenAPI document they describe, with schemas inferred from the saved examples; `--postman-environment=env.json` resolves its variables with an exported environment. See [Postman collections](docs/POSTMAN.md).
- RAML 1.0 and 0.8, with `!include`, libraries, traits and resource types: read as the OpenAPI document they describe. See [RAML](docs/RAML.md).
- HTTP Archives (HAR), as the browser's developer tools or a proxy save them, for an API with no specification: the API calls are read as examples, like a Postman collection. See [HTTP Archives](docs/HAR.md).
- Models, enums, typed collections, maps, discriminators, `allOf`/`oneOf`/`anyOf` within limits.
- Path, query, header and cookie parameters; JSON, forms, multipart, text and binary bodies; exact/range/default response selection.
- Security: API key, HTTP basic/bearer, OAuth2 and OpenID Connect (a token you supply, or a token provider such as `OAuth2ClientCredentials`) an OpenID Connect scheme's `openIdConnectUrl` (the generated client offers `Client::openIdDiscovery()`, which fetches the provider's endpoints) and, in OpenAPI 3.1, `mutualTLS` (a `ClientCertificate` the default Guzzle transport presents in the TLS handshake of the operations that require it), selected per operation. OAuth2 endpoints and scopes are not generated into the SDK.

Not supported (rejected, not ignored): remote `$ref`, structured XML/CSV models and the more exotic schema compositions. The exact list is in [SUPPORTED_SCOPE.md](docs/SUPPORTED_SCOPE.md).

## Performance on the same API contracts

The corrected local candidate and OpenAPI Generator 7.26.0 (PHP, Guzzle, modern templates) generated SDKs from the same five contracts. The 2026-12-11 follow-up used PHP 8.4.28 and a simulated HTTP transport. The warm figures are medians across 32 paired runs. The Stripe first-call figures use 24 paired runs. Size counts actual bytes, in decimal MB.

| SDK and scenario | Generated PHP, candidate / OAG | Installed, candidate / OAG | Latency, candidate / OAG |
| --- | ---: | ---: | ---: |
| PokeAPI, one Pokémon | 0.95 / 5.15 MB | 3.74 / 6.68 MB | 2.48 / 6.45 ms warm |
| Casafari, types | 0.96 / 4.74 MB | 3.75 / 6.28 MB | 105.7 / 133.8 µs warm |
| Wikimedia, top articles | 0.24 / 1.82 MB | 3.03 / 3.34 MB | 0.86 / 1.56 ms warm |
| met.no, compact forecast | 0.06 / 0.39 MB | 2.85 / 1.88 MB | 0.61 / 1.63 ms warm |
| Stripe, client + first call | 11.03 / 66.84 MB | 13.82 / 68.83 MB | 4.18 / 89.63 ms without OPcache |

The candidate generated all 807 operations across the five contracts. With a warmed OPcache file cache, Stripe client setup plus first call took 1.65 ms versus 15.17 ms. Casafari's location lookup took 48.8 µs warm versus 44.4 µs. A single small SDK such as met.no can install more bytes because it includes the shared runtime. The earlier accounts and orders runs cover the first-call cost of small responses. [Follow-up and raw data](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md) · [Earlier startup measurements](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

Against our published packages, warm calls took 24.7% less time for one Pokémon and returned to the published level for Casafari types. The control using Wikimedia's native constructor found no repeatable slowdown. Stripe's warm list of 50 customers took 8.8–9.0% less time. PokeAPI list startup took 3.88 versus 4.08 ms in the integrated run and 4.09 versus 4.11 ms in the separate native control. [Regression measurements](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

The generated resource uses named arguments for the query and exposes the response as typed properties.

```php
$client = \PokeApiSDK\Client::connect(new \PokeApiSDK\Configuration());
$pokemon = $client->resource(\PokeApiSDK\Resources\Api\V2\Pokemon::class);
echo $pokemon->getById('25')->name;

$query = new \PokeApiSDK\Params\Query\Api\V2\Pokemon\Get(limit: 20);
$page = $pokemon->get($query);
```

- **A model is plain typed properties**. PHP 8.4 property hooks enforce the declared constraints on assignment.
- **Authentication works from the contract**. For OAuth2 client credentials, give the SDK a client ID and secret. It fetches and refreshes the token and retries after a 401.
- **Errors are typed**. An error body described by the contract arrives as a typed ApiException error, with one shared type for identical bodies.
- **Policies live in one Configuration**. Configure retries, redirects, timeouts, middleware, proxies and servers there.
- **Unsupported operations are reported**. Use the inspect option to see required features and skip-unsupported to generate the executable operations.

See the runtime's [performance notes](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/why.md) and the [commercial generator comparison](docs/COMPARISON.md).n
## Documentation

**[Everything it can do](docs/CAPABILITIES.md)** · [Supported scope](docs/SUPPORTED_SCOPE.md) · [Postman collections](docs/POSTMAN.md) · [RAML](docs/RAML.md) · [HTTP Archives](docs/HAR.md) · [Design and naming](docs/SDK_DESIGN.md) · [Public API](docs/PUBLIC_API.md) · [Ready-to-use client](docs/READY_TO_USE_CLIENT.md) · [Try without local PHP](docs/TRY_WITHOUT_LOCAL_PHP.md) · [Changelog](CHANGELOG.md) · [Releasing](RELEASING.md) · [Roadmap](pendientes.md)

One document per feature area lives in [docs/](docs/): forms, query arrays and objects, path styles, cookies, responses, error payloads, schema rules and more.

## Development

```bash
composer install
composer validate --strict --no-check-lock
bash ci/run-tests.sh --coverage
```

CI runs PHPUnit on PHP 8.4 and 8.5, minimum compatible dependencies, an advisory audit, and installs and smoke-tests generated SDKs.

## License

MIT — [LICENSE](LICENSE).
