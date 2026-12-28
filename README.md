# SDK Generator

[![PHP package CI](https://github.com/sdk-generator/sdk-generator/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sdk-generator/sdk-generator/actions/workflows/ci.yml)
[![MIT license](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Turn an API contract into a PHP package your team can install with Composer. Call a resource method, edit a typed DTO and let the SDK handle the wire format. When the contract changes, generate a fresh package and review the diff.

**Version 5** generates for [SDK Runtime 4](https://github.com/sdk-generator/sdk-runtime/tree/v4.0.0). If you maintain an existing client, read the [migration guide](docs/MIGRATING.md) or use the [4.0.0 documentation](https://github.com/sdk-generator/sdk-generator/tree/v4.0.0).

## Build a package

Use PHP 8.4+ with intl, cURL and tokenizer. Install the generator on your build machine.

```sh
composer require --dev sdk-generator/sdk-generator:^5.0
php vendor/bin/generate-sdk.php --inspect api.yaml
php vendor/bin/generate-sdk.php api.yaml build/accounts 'Example\Accounts' example/accounts
```

Choose a **new output directory**. The generator checks PHP syntax and filenames before making the package visible. Keep hand-written application code outside it.

OpenAPI, Swagger, [RAML](docs/RAML.md), [Postman](docs/POSTMAN.md), [Insomnia](docs/INSOMNIA.md) and [HAR](docs/HAR.md) share the same PHP compiler. Start with [inspection](docs/CONTRACT_INSPECTION.md) to see assumptions and repairs.

For [OpenAPI 3.1 references and security roles](docs/SUPPORTED_SCOPE.md#openapi-31-references-and-security-roles), run `php vendor/bin/generate-sdk.php --strict api.yaml build/checked 'Example\Accounts' example/accounts` to check the contract without repairs.

## Use the SDK

Run `composer install` in the package generated from the [Accounts contract](tests/fixtures/accounts-openapi31.json). This example uses the unreleased [DTO namespaces](docs/COMPILER.md#dto-namespaces). With Generator 5.0.0, import `Example\Accounts\DTO\NewUser` and `Example\Accounts\Query\GetUserQuery`.

```php
require __DIR__ . '/vendor/autoload.php';

use Example\Accounts\AccountsSDK;
use Example\Accounts\Api\UsersApi;
use Example\Accounts\DTOs\NewUser;
use Example\Accounts\Query\Users\ById\Get as GetUserQuery;
use SDKRuntime\Connector;

AccountsSDK::connect(new Connector('https://api.example.test/v1', http_errors: true));

$query = new GetUserQuery();
$query->verbose = false;
$user = UsersApi::getById(7, query: $query);

$body = new NewUser();
$body->name = 'Ana';
$created = UsersApi::post($body);
```

The application installs the SDK. Composer brings in **SDK Runtime 4** for hydration and validation, [**SDK Client 0.2**](https://github.com/sdk-generator/sdk-client) for HTTP, authentication and message formats, and [**Typed Array 2**](https://github.com/sdk-generator/typed-array) for typed lists and maps. All three are independently usable libraries. The generator stays on the build machine.

**Unreleased.** When a DTO field always carries the same value, the compiler can expose it as a [wire constant](docs/COLLECTIONS.md#fixed-fields-and-unions). The SDK supplies the value on every request. Generated DTOs expose [extra JSON fields](docs/COLLECTIONS.md#extra-response-fields) as editable properties and include them when you send the DTO. Both features require the matching SDK Runtime update.

[Resource classes and parameter groups](docs/COMPILER.md#how-names-are-assigned) follow the URL. For `GET /users/{id}`, import `Query\Users\ById\Get` for the query and pass the ID directly to `UsersApi::getById()`.

[Inline enum names](docs/COLLECTIONS.md#enum-names) follow the parent and field. Stripe uses `Enums\V1\SetupIntents\PostUsage` and `Enums\V1\Sources\PostUsage` for its two `usage` fields. Matching inline choices for the same field share a type across operations and lists. A nested field such as `Source::$type` can use `Enums\Source\Type` to keep `Enums\SourceType` available for `source_type`. Explicit references keep their declared names.

[Component names](docs/COLLECTIONS.md#names-and-validation) follow the schema path. Inline DTOs follow the request path. Equivalent bundled declarations share one class at the root of their type directory, such as `DTOs\Status`. The [RAML reader](docs/COMPILER.md#how-names-are-assigned) also reuses records across JSON includes, such as `ElifeSDK\DTOs\IIIFImage`. When a contract combines records with `allOf`, required fields keep their declared types even when another branch supplies the type.

[Objects without named fields](docs/COLLECTIONS.md#objects-without-named-fields) can be passed directly as `stdClass`. The generated operation checks property counts before sending the request.

## What changes at scale

The [operation inventory](docs/OPERATION_COVERAGE.md) maps 3,989 callable operations to the 25 selected inputs. Review the [missing routes](docs/operation-gaps.csv) before using those inputs as a complete description of a provider.

We regenerated 25 packages twice. The output was reproducible and covered all 3,984 existing method and path pairs plus five commercetools POST operations. [Measurements and limits](docs/COMPARISON.md) distinguish generation, installed dependencies and the cost of a call.

## Guides

- [Build from a checkout, inspect inputs and use the PHP compiler](docs/COMPILER.md)
- [Connections, accounts, authentication, parameters and errors](docs/RUN_GENERATED_SDK.md)
- [Models, wire names, validation and collections](docs/COLLECTIONS.md)
- [Capabilities and contract catalog](docs/CAPABILITIES.md) · [Coverage limits](docs/SUPPORTED_SCOPE.md)
- [Tests](tests/README.md) · [Contributing](CONTRIBUTING.md) · [Changes](CHANGELOG.md) · [Roadmap](pendientes.md)

Released under the [MIT license](LICENSE).
