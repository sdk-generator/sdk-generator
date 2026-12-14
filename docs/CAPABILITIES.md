# Everything it can do

This page explains what **sdk-generator** reads and what its generated Composer packages can do with their dependencies, [sdk-runtime](https://github.com/sdk-generator/sdk-runtime) and [typed-array](https://github.com/sdk-generator/typed-array).

- [In one minute](#in-one-minute)
- [1. Read any description of an API](#1-read-any-description-of-an-api)
- [2. Write a typed SDK](#2-write-a-typed-sdk)
- [3. Validation by types](#3-validation-by-types)
- [4. Everything an HTTP call needs](#4-everything-an-http-call-needs)
- [5. Authentication](#5-authentication)
- [6. Contracts as they are published](#6-contracts-as-they-are-published)
- [7. The runtime without a specification](#7-the-runtime-without-a-specification)
- [8. Performance and installed size](#8-performance-and-installed-size)
- [9. Proven on real APIs](#9-proven-on-real-apis)
- [10. What it does not do (yet)](#10-what-it-does-not-do-yet)

## In one minute

```bash
php bin/generate-sdk.php api.yaml build/acme-sdk 'Acme\Sdk' acme/sdk      # or api.raml, collection.json, capture.har
```

```php
AcmeSDK::configure($config);

$user = Users::getById(88);    // a typed model, not an array
echo $user->email;             // ?string

$new = new NewUser();
$new->age = 200;               // refused on this line: the contract says maximum 150
$created = Users::post($new);  // the OAuth2 token is fetched and renewed for you
```

| | |
| --- | --- |
| **Input** | OpenAPI 3.0/3.1/3.2, Swagger 2.0 (JSON or YAML), RAML 1.0/0.8, Postman collections v2.1/v2.0 (with an environment), Insomnia v5 API designs and HTTP collections, and HTTP Archives (HAR). |
| **Output** | A Composer package: typed models with PHP 8.4 property hooks, backed enums, typed collections and maps, one method per operation, typed errors. |
| **SDK dependencies** | `sdk-runtime` provides HTTP transport, authentication, retries, redirects, streaming and server configuration. `typed-array` provides typed collections. Composer installs both packages. |
| **Cost** | Generated code 6× to 7× smaller than OpenAPI Generator's, a call up to 2× faster and with up to 4× less memory on real contracts. |
| **Proven** | 25 generated SDKs released on GitHub from OpenAPI, Swagger, RAML, Postman and HAR contracts, about 4,000 operations, from 4 to 1,004 operations each, all clean at PHPStan's maximum level. |

## 1. Read any description of an API

Every input becomes the same internal OpenAPI 3.1 document, so the audit, the repairs, `--strict`, `--inspect`, `--skip-unsupported` and the SDK written are identical whatever the source.

| Input | Recognised by | What is read | Details |
| --- | --- | --- | --- |
| **OpenAPI 3.0.x, 3.1.x, 3.2.x** | `openapi` | The whole supported subset. 3.2 is read as 3.1 (what 3.2 adds is not executed). | [Supported scope](SUPPORTED_SCOPE.md) |
| **Swagger 2.0** | `swagger` | Same path as OpenAPI; a Swagger document and its OpenAPI 3.1 twin give the same SDK (tested on six fixtures). `--server=` supplies a missing `host`. | [Supported scope](SUPPORTED_SCOPE.md) |
| **RAML 1.0 and 0.8** | First line `#%RAML` | `!include` (confined to the document's folder), libraries, traits, resource types with parameters and `<<name \| !function>>`, extensions and overlays. Types become schemas (inheritance becomes class inheritance), JSON schemas keep their definitions, OAuth 2.0 / Basic / API key map to OpenAPI. | [RAML](RAML.md) · [Compatibility kit](RAML.md#raml-10-compatibility-kit) |
| **Postman collections v2.1 / v2.0** | `info.schema` | Servers from URLs and variables, folders as tags, `:id` and `{{id}}` as path parameters, schemas inferred from saved examples and bodies, envelopes named after what they wrap (`Book`, `BookEnvelope`), collection/folder/request auth. `--postman-environment=env.json` resolves variables with an exported environment. Tested on Twitter's API v2 collection (82 requests). | [Postman collections](POSTMAN.md) |
| **Insomnia v5** | Top-level `type` for an API design or HTTP collection | OpenAPI from an inline design, or requests and examples from a collection. | [Insomnia exports](INSOMNIA.md) |
| **HTTP Archives (HAR 1.2)** | `log.entries` | What the browser's developer tools, a proxy or Playwright record: the API calls are kept (pages, assets, preflights and other sites are left out), the common prefix is the base path, identifiers in the path become parameters (`/books/{bookId}`), calls of one operation are merged, `Authorization` / API key headers give the authentication. **No recorded value is copied into the SDK.** | [HTTP Archives](HAR.md) |
| **Local files** | `--resolve-local-references` | `$ref` to other local files, confined to `--reference-root`. | [File references](FILE_REFERENCES.md) |

Input conversions report their assumptions as inspection warnings (`postman_inference`, `insomnia_inference`, `har_inference`, `raml_conversion`).

## 2. Write a typed SDK

What a contract describes becomes ordinary PHP 8.4, without getters, setters or array plumbing:

| Contract | Generated PHP |
| --- | --- |
| An object schema | A `DTO` with native typed properties (`public ?string $email`), renamed for PHP when the wire name is not a valid identifier |
| `enum` | A backed `enum` |
| An array | A typed list on [typed-array](https://github.com/sdk-generator/typed-array): the library's `StringArray`, `IntegerArray`... for plain scalars, or a class next to its item (`Collections\UserArray`, `/** @extends TypedArray<User> */`, so PHPStan knows the items). See [Collections](COLLECTIONS.md) |
| `additionalProperties` | A typed `Map` |
| `allOf` with one parent | PHP class inheritance; refinements of the parent are merged |
| `oneOf` / `anyOf` | A union class that recognizes its branch by a declared discriminator, or else by marks computed at generation (JSON type, required members, fixed values); branches nothing tells apart are built as the model they extend. No schema is embedded (`--union-schemas` embeds them for whole-schema checks) |
| Type sets (`[string, integer]`) | Native PHP union types (`int\|string`) |
| `readOnly` / `writeOnly` | Not required or not sent in the direction where they do not apply |
| An operation | A static method on the class of its route (`Users::getById(88)`) and the same method on an instance client (`Client::connect($config)->resource(Users::class)`) |
| Parameters | `Params\Query`, `Headers`, `Params\Cookie` and `PathParams`, with typed constructors/hooks, one class per location (`GetParams`/`PostParams` and `--legacy-inputs` were removed in 4.0.0) |
| An error body | A typed `ApiException::$error`; identical error bodies across operations are one shared class (Casafari: 79 error classes became 7) |
| Servers and variables | Named servers you choose in `Configuration`, variables validated against their enum |

Names are stable: the same document always gives the same classes, and a name PHP reserves (`List`, `Default`) gets a predictable suffix. Generated code is formatted (PSR-12 plus indentation rules) and passes PHPStan at its maximum level. See [Design and naming](SDK_DESIGN.md), [Responses](RESPONSES.md), [Error payloads](ERROR_PAYLOADS.md) and [Schema aliases](SCHEMA_ALIASES.md).

## 3. Validation by types

PHP checks declared types on assignment. The SDK checks the rules that depend on the complete request when you build or explicitly validate it.

- **The PHP type is the first rule.** A property is natively typed, so `$location->id = 'abc'` on an integer is a `TypeError`, not a value stored and sent. OpenAPI Generator's setters take untyped parameters and store it.
- **Assignment and construction.** PHP 8.4 hooks enforce supported model property rules. Typed collections check their own item and list rules on writes such as `append` and `$list[] = $x`. Generated JSON Schema rules cover supported constraints that need to inspect multiple values.
- **Request validation.** Call `$dto->validateForRequest()` after building a DTO in steps or changing a nested value. Operations check native bodies, including [constraints on individual list items](COLLECTIONS.md#where-each-rule-is-checked).
- **Response validation.** Hydration preserves values compatible with the response type. An incompatible value raises `InvalidResponseException` with the raw response. Use `$dto->validateForResponse()` or `$list->validateContents()` to check received data explicitly.
- **Formats** (`date-time`, `uuid`, `email`, `ipv4`...) are documentation, as JSON Schema says, and are asserted with `--validate-formats`. `int32` is always asserted, since PHP has no 32-bit integer.

Messages say where and why: `Validation maxLength failed at Acme\Accounts\DTOs\NewUser::name (limit 50).` Details: the runtime's [validation guide](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/validation.md) and [formats](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/FORMATS.md); this repository's [schema rules](SCHEMA_RULES.md).

## 4. Everything an HTTP call needs

| Area | What is supported | Details |
| --- | --- | --- |
| Path parameters | `simple`, `label`, `matrix`, reserved expansion (a placeholder that is the rest of a path keeps its slashes) | [Path styles](PATH_STYLES.md), [Simple parameters](SIMPLE_PARAMETERS.md) |
| Query | `form`, `spaceDelimited`, `pipeDelimited`, `deepObject` at any depth (Stripe's `created[gt]`, `expand[0]`), Swagger collection formats, JSON content parameters | [Query arrays](QUERY_ARRAYS.md), [Query objects](QUERY_OBJECTS.md), [Object parameters](OBJECT_PARAMETERS.md) |
| Headers and cookies | Typed header parameters, cookie parameters and API keys in cookies | [Cookies](COOKIES.md) |
| Bodies | JSON (models, maps, lists, scalars, `null`), URL-encoded and multipart forms nested at any depth, file uploads and lists of files, text and raw bytes, `+json` vendor types | [Request bodies](REQUEST_BODIES.md), [Forms](FORMS.md), [MIME](MIME_MEDIA.md) |
| Empty, omitted, `null` | Three different things on the wire, kept apart | [Empty values](EMPTY_VALUES.md) |
| Empty objects | An object with nothing to type is `\stdClass`, with no generated class; optional empty forms disappear from the signature | [Empty objects](EMPTY_OBJECTS.md) |
| Responses | Exact, range (`4XX`) and `default` status selection; several media types per status; headers; bodies with no content | [Responses](RESPONSES.md) |
| Files and streams | Downloads as PSR-7 streams, never loaded whole into memory; raw CSV/XML/text kept as bytes | [Downloads](DOWNLOADS.md), [Raw media](RAW_MEDIA.md) |
| Transport | Guzzle by default, any PSR-18 client, or your own; middleware; compression; tests without a network | [Transport](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/transport.md) |
| Policies | Timeouts (30 s by default), retries honouring `Retry-After`, redirects with a browser's safeguards, proxies: one `Configuration`, all opt-in | [Transport](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/transport.md) |
| Servers | Several named servers (live, sandbox), server variables, an operation on another server | [Server routes](SERVER_ROUTES.md) |

## 5. Authentication

Declared once by the contract, chosen per operation, with alternatives (OR) and combinations (AND):

- **API key** in a header, the query or a cookie; **HTTP basic**; **bearer**.
- **OAuth2** with the token **fetched, kept, renewed before it expires and replayed once after a `401`**: client credentials, authorization code with PKCE, password and implicit grants; scope checks; your own token source.
- **OpenID Connect**: discovery (`Client::openIdDiscovery()`) and ID token validation.
- **Mutual TLS**: a client certificate presented in the handshake of the operations that require it.

OpenAPI Generator's PHP client gives you `setAccessToken($token)`; obtaining and renewing the token is your code. Details: [Authentication](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/authentication.md).

## 6. Contracts as they are published

Real contracts break their own specification. The generator handles them in three ways, and always tells you which:

- **Repair what has one obvious reading**, without guessing, and report each repair as a `repaired_defect`: a path placeholder nobody declared, a `type: string` beside a `oneOf` of objects, a multipart body that is one binary string, an enum that lists a value twice, two paths that are the same URL. uDA's contract (24 undeclared placeholders) and Sendbird's generate as published.
- **`--strict`** refuses all of those, and anything it cannot execute, for a contract you control.
- **`--skip-unsupported`** leaves out the operations it cannot execute, lists them, and generates the rest.
- **`--inspect` / `--dry-run`** says what a contract needs, what would be repaired and what is not supported, without writing a file. Usable as a library (`DocumentInspector`). See [Contract inspection](CONTRACT_INSPECTION.md).

Nothing unsupported is silently ignored: it is refused with a message that names where.

## 7. The runtime without a specification

Install `sdk-generator/sdk-runtime` directly to write an API client by hand. Your client declares operations and models. The runtime provides HTTP transport, authentication, retries, hydration, validation and errors. [redsys-sdk](https://github.com/sdk-generator/redsys-sdk) is written this way, with Redsys's HMAC signature around two operations. Recipe: [Writing an API client by hand](https://github.com/sdk-generator/sdk-runtime/blob/main/docs/writing-an-sdk-by-hand.md).

To generate a client from recorded traffic, use a browser HAR file or a Postman collection as input (section 1).

## 8. Performance and installed size

The [2026-12-11 follow-up in the README](../README.md#performance-on-the-same-api-contracts) gives the measured latency and installed size for five SDKs. It includes the isolated changes to nested allOf DTOs and scalar collections and the direct-constructor timing control for Wikimedia. [Full results](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md)

The shared runtime implements transport, authentication and validation for all generated SDKs in a Composer project. Typed DTOs hydrate JSON, and generated DTOs can construct their typed maps directly. Form bodies inherit from Model, whose assignment hooks and validation work on already-typed values. Only the classes used by a call are autoloaded.

The size and speed tradeoffs depend on the contract, payload and startup conditions. The [small-API startup benchmarks](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup) cover first-call cost and OPcache. The [commercial comparison](COMPARISON.md) covers Fern, Speakeasy and APIMatic.

## 9. Proven on real APIs

The 25 generated SDKs use published contracts or contracts reconstructed from API documentation. They pass PHPStan at its maximum level and have their own GitHub releases. The table also includes the hand-written Redsys SDK, which uses the runtime directly.

| SDK | Operations | Source |
| --- | ---: | --- |
| [infobip-sdk](https://github.com/sdk-generator/infobip-sdk) | 1,004 | Published OpenAPI: SMS, WhatsApp, voice, email, RCS... |
| [commercetools-sdk](https://github.com/sdk-generator/commercetools-sdk) | 828 | Published RAML 1.0 reference (5 binary/deprecated operations left out) |
| [stripe-sdk](https://github.com/sdk-generator/stripe-sdk) | 612 | Published OpenAPI 3.0 |
| [sendgrid-sdk](https://github.com/sdk-generator/sendgrid-sdk) | 391 | 46 published OpenAPI 3.1 documents merged into one |
| [marketo-sdk](https://github.com/sdk-generator/marketo-sdk) | 381 | Published Swagger 2.0, four APIs |
| [mailjet-sdk](https://github.com/sdk-generator/mailjet-sdk) | 151 | Published OpenAPI 3.1 |
| [gocardless-sdk](https://github.com/sdk-generator/gocardless-sdk) | 138 | Published OpenAPI 3.0 |
| [sendbird-sdk](https://github.com/sdk-generator/sendbird-sdk) | 92 | Published OpenAPI, with its defects repaired |
| [deepl-sdk](https://github.com/sdk-generator/deepl-sdk) | 66 | Published OpenAPI |
| [mollie-sdk](https://github.com/sdk-generator/mollie-sdk) | 61 | Mollie's own Postman collection (GPL-3.0, not copied), HAL lists typed one by one |
| [elife-sdk](https://github.com/sdk-generator/elife-sdk) | 48 | Published RAML 1.0 with draft-04 JSON schemas, one correction; 123 of 125 real calls matched |
| [casafari-sdk](https://github.com/sdk-generator/casafari-sdk) | 46 | Published OpenAPI 3.1 |
| [neutrinoapi-sdk](https://github.com/sdk-generator/neutrinoapi-sdk) | 27 | Published OpenAPI |
| [floorfy-sdk](https://github.com/sdk-generator/floorfy-sdk) | 26 | Reconstructed from its documentation |
| [aplazame-sdk](https://github.com/sdk-generator/aplazame-sdk) | 23 | Reconstructed from its documentation |
| [uda-sdk](https://github.com/sdk-generator/uda-sdk) | 17 | Published OpenAPI, 24 undeclared placeholders repaired |
| [catastro-sdk](https://github.com/sdk-generator/catastro-sdk) | 16 | Written from the service's documentation, tested against the live service |
| [trustpilot-sdk](https://github.com/sdk-generator/trustpilot-sdk) | 11 | OpenAPI 3.2 |
| [dog-ceo-sdk](https://github.com/sdk-generator/dog-ceo-sdk) | 11 | HAR of 19 real calls (no published description), no key |
| [rick-and-morty-sdk](https://github.com/sdk-generator/rick-and-morty-sdk) | 8 | Community Postman collection, no key |
| [spaceflight-news-sdk](https://github.com/sdk-generator/spaceflight-news-sdk) | 7 | Published OpenAPI, no key |
| [nager-date-sdk](https://github.com/sdk-generator/nager-date-sdk) | 6 | Published OpenAPI, no key |
| [themealdb-sdk](https://github.com/sdk-generator/themealdb-sdk) | 6 | HAR of 13 real calls (no published description), test key |
| [frankfurter-sdk](https://github.com/sdk-generator/frankfurter-sdk) | 5 | Published OpenAPI 3.1, no key |
| [restb-sdk](https://github.com/sdk-generator/restb-sdk) | 4 | Reconstructed from its public SDK |
| [redsys-sdk](https://github.com/sdk-generator/redsys-sdk) | 4 + signing | The runtime by hand (section 7) |

Besides these, CI generates SDKs from the unmodified contracts of Swagger Petstore (v2 and v3), Frankfurter and httpbin and calls the real servers. [SDK Benchmark](https://github.com/sdk-generator/sdk-benchmark) measures PokeAPI, Wikimedia and met.no. Every API added found something to fix, and each fix is a regression test.

**Quality gates on every change:** PHPUnit on PHP 8.4 and 8.5, minimum dependency versions, an advisory audit, generated SDKs installed and analysed at PHPStan max, and HTTP smoke tests against a local server.

## 10. What it does not do (yet)

- **PHP 8.4 or newer only** (property hooks). OpenAPI Generator's client runs on 8.1.
- **PHP only.**
- Not yet all of OpenAPI: remote `$ref`, structured XML/CSV models (they are kept as raw text), and some exotic schema compositions are refused, with a message. The exact list is in [Supported scope](SUPPORTED_SCOPE.md).
- **Answers are trusted**: a length or range is not checked on a response (PHP's type errors still are).
- WSDL/SOAP, GraphQL schemas, API Blueprint, AsyncAPI, gRPC, Insomnia v4 and Bruno remain in the [roadmap](../pendientes.md).
