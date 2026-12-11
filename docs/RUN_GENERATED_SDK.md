# Generate, install and use a PHP SDK

Run the generator with PHP 8.4+, the `intl` extension and Composer 2.2+. The generator produces a distinct Composer package with its own `composer.json`. An application can consume a published SDK by installing that package.

## 1. Build from a supported JSON or YAML specification

From the sdk-generator repository (after composer install):

~~~sh
php bin/generate-sdk.php \
  tests/fixtures/accounts-openapi31.json \
  build/accounts-sdk \
  'Example\AccountsSdk' \
  example/accounts-sdk
~~~

The CLI takes the input specification, an absent or empty destination directory, a valid root PHP namespace and a `vendor/package` Composer name. When Composer installed the generator, run `php vendor/bin/generate-sdk.php` with the same arguments.

YAML files with a `.yaml` or `.yml` extension use the same command and generation pipeline; for example, replace the input path with `contract.yaml`.

The output contains typed PHP model classes, backed enums, TypedArray collections, operation interfaces and a working API client, plus its own composer.json. It is deterministic for the supported contract subset.

## 2. Install the generated package independently

~~~sh
cd build/accounts-sdk
composer install
~~~

The generated 4.x SDK lists three direct requirements in its own `composer.json`.

```json
{
  "require": {
    "sdk-generator/sdk-runtime": "^3.0.0",
    "sdk-generator/typed-array": "^1.5.0",
    "php": "^8.4"
  }
}
```

Composer installs the runtime for HTTP and shared client behavior, and typed-array for collections. The application installs the SDK. The build process uses `sdk-generator` to produce it. SDKs produced with the published 3.0.0 generator in separate-input mode use runtime `^2.1`.

For an unpublished local checkout, configure Composer path repositories before installing the generator or the generated package. Run this from the checkout, using the dependency worktrees you want to test:

~~~sh
SDK_RUNTIME_PATH=/abs/path/sdk-runtime SDK_RUNTIME_ALIAS=3.0.0 \
  TYPED_ARRAY_PATH=/abs/path/typed-array TYPED_ARRAY_ALIAS=1.5.0 \
  bash ci/use-runtime.sh .
composer update
~~~

For the generated package, call the same script from the generator checkout with `build/accounts-sdk` as its argument and run Composer in that directory. Use the published dependencies for distribution.

## 3. Use typed endpoint methods with no HTTP setup

~~~php
require '/path/to/build/accounts-sdk/vendor/autoload.php';

$config = new \Example\AccountsSdk\Configuration();
$config->baseUrl = 'https://api.example.test/v1';
$client = \Example\AccountsSdk\Client::connect($config);
$user = $client->resource(\Example\AccountsSdk\Resources\Users::class)->getById(88); // Example contract's GET /users/{id}
echo $user->name;                 // Native PHP string property

$new = new \Example\AccountsSdk\DTOs\NewUser();
$new->name = 'Grace';
$new->validateForRequest();
$created = $client->resource(\Example\AccountsSdk\Resources\Users::class)->post($new); // Example contract's POST /users
~~~

This example specification is **synthetic**. Replace the host with a real API compatible with the specification before performing live requests. In offline CI, a mock Guzzle handler is used instead of real HTTP.

## 4. Advanced: PSR-18 client and headers

~~~php
$config = new \Example\AccountsSdk\Configuration();
$config->baseUrl = 'https://api.example.test/v1';
$config->httpClient = $yourPsr18Client; // e.g. Guzzle with a configured HandlerStack
$config->securityCredentials = new \SDKGenerator\Runtime\Security\SecurityCredentials([
    'bearerAuth' => $token,
]);
$client = \Example\AccountsSdk\Client::connect($config);
~~~

The credential keys are security scheme names from the OpenAPI document. API keys use the same string form. HTTP Basic uses `new \SDKGenerator\Runtime\Security\BasicAuthCredentials($username, $password)`. The generated client applies credentials only to secured operations and honors OpenAPI's AND/OR requirements. A missing complete credential alternative fails before transport. Query API keys become part of the URL.

API operations are instance methods grouped by route. Every client has independent connection state. `resource(Type::class)` explicitly shares a client's transport, credentials and middleware; DTOs remain ordinary instances.

Instance route classes are under `Resources`, mirror the route hierarchy, and extend `Client` to reuse request construction and the shared transport. HTTP errors identify the method and route (for example, `GET /users/{id}`), not an arbitrary OpenAPI `operationId`. Named schemas keep their hierarchy under `DTOs` and are reused for requests and responses. Inline JSON bodies use `DTOs/<route>/<Verb>.php`, inline form bodies use `Bodies/Form/<route>/<Verb>.php`, and inline responses use `Responses`. See [the full location table and optional query/header arguments](SEPARATE_INPUTS.md). Enums and typed collections are nested in folders derived from their owning schema. Schema identifiers flattened with `__` become folders under the documented [naming policy](SDK_DESIGN.md). Provider prefixes and numbered variants remain distinct; referenced schemas keep their identity even when used by one field. Simple unions with `null` map to PHP nullable types.

For `oauth2` and `openIdConnect`, pass a token string or a provider such as `OAuth2ClientCredentials` or `OAuth2AuthorizationCode` under the scheme name in `SecurityCredentials`. Configure the provider's endpoints and scopes. The runtime sends the bearer token and can renew and replay once after a 401. Call `validateForRequest()` on a DTO for a complete check of its supported rules and modified nested values before shipping it. [Supported scope](SUPPORTED_SCOPE.md)

## Verify without local PHP

Open [Downloadable SDK previews](https://github.com/sdk-generator/sdk-generator/actions/workflows/sdk-preview.yml) for the real GitHub Actions steps and downloadable source-only ZIP artifacts of Accounts and Catalog. See [TRY_WITHOUT_LOCAL_PHP.md](TRY_WITHOUT_LOCAL_PHP.md).
