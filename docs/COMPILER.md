# Generate a PHP SDK

## Build the Accounts example

From a checkout with PHP 8.4+, intl, cURL, tokenizer and Composer, run the following commands. The first command installs the tools used for development.

```sh
composer install
php bin/generate-sdk.php --inspect tests/fixtures/accounts-openapi31.json
php bin/generate-sdk.php --strict tests/fixtures/accounts-openapi31.json \
  build/accounts 'Example\Accounts' example/accounts
composer install --working-dir=build/accounts
php ci/accounts.php build/accounts
```

The last command uses an in-memory transport. It checks GET, POST, missing required data, nested data and a one-call account override without contacting an API. When installed as a Composer dependency, use `vendor/bin/generate-sdk.php` with your own contract.

The arguments are the local source file, a destination that does not exist, an optional PHP namespace and a Composer package name. Omit the namespace to derive it from the document title. Supplying it explicitly keeps the root stable across title changes.

## Options

| Option | Effect |
| --- | --- |
| `--inspect` or `--dry-run` | Write a [JSON diagnostic report](CONTRACT_INSPECTION.md) without creating a package. |
| `--strict` | Refuse generation that needs repairs. Check warnings as well, especially with inferred inputs. |
| `--repair` | Apply known, reported corrections. This is the default outside strict mode. |
| `--skip-unsupported` | Explicitly omit unsupported operations and report them. Review the list before shipping. |
| `--validate-formats` | Enable the supported format checks in the normalized contract. |
| `--server=URL` | Supply an origin when the document omits it. |
| `--resolve-local-references` | Load a local [OpenAPI or Swagger file graph](FILE_REFERENCES.md). |
| `--reference-root=DIR` | Limit the local graph to a directory. Requires local reference resolution. |
| `--postman-environment=FILE` | Supply variables for [Postman](POSTMAN.md) or [HAR](HAR.md). Treat the environment as private. |

Strict mode cannot be combined with repair or omission. The CLI returns 2 for invalid usage and 1 for failed generation. Inspection returns 1 when strict acceptance fails, even when a repaired package could be generated.

## Use the compiler from PHP

```php
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;

$source = new Source();
$contract = $source->read('api.yaml', strict: true);
$compiler = new Compiler('Example\Accounts', 'example/accounts');
$count = $compiler->write($contract, 'build/accounts');
```

`Source::read()` returns an `ApiContract`. Pass `repair: true` explicitly to opt into corrections through PHP. Read `$source->notes` for the diagnostics of the most recent read. `Compiler::files($contract)` yields relative paths and contents if your build needs an in-memory comparison. `write()` stages the files next to the destination and renames the directory only after validation. A pre-existing directory, even an empty one, is refused.

## How names are assigned

The namespace determines the SDK root. Resource paths determine the API classes. `GET /users/{id}` becomes `UsersApi::getById()`. A single plain scalar placeholder is a direct argument. Parameters that need coordinated encoding or constraints use a typed group.

The URL determines each namespace segment. A numeric segment such as `1` becomes `Resource1`. A parameter such as `{sender}` becomes `BySender`. The resource class omits a final placeholder and the method names the path arguments.

For example, GET and PUT on `/whatsapp/1/senders/{sender}/flows/{flowId}/json` in Infobip use the same path class. With a configured connector, the read looks like this.

```php
use InfobipSDK\Api\Whatsapp\Resource1\Senders\BySender\Flows\ByFlowId\JsonApi;
use InfobipSDK\Path\Whatsapp\Resource1\Senders\BySender\Flows\ByFlowId\Json;

$path = new Json(['sender' => '44123456789', 'flowId' => '42']);
$flow = JsonApi::getBySenderAndFlowId($path);
```

Descriptions and examples do not give a path a new name. When the path constraints differ between methods on one URL, the HTTP verb distinguishes the parameter classes. The runtime rejects unresolved placeholders. Generated path fields keep length, range and pattern checks.

The `Query`, `Headers` and `Cookies` folders follow the full URL and HTTP verb. For example, the query of `GET /users/{id}` is `Query\Users\ById\Get`. A response header group adds the HTTP status, such as `Response200`.

The RAML reader groups equivalent records from included JSON schemas before assigning names. A shared type can live directly under `DTOs`, such as `ElifeSDK\DTOs\IIIFImage`. When different shapes share a title, a common source family or parent field can qualify the name. For example, `Quote` accepts paragraphs, while `PromotionalCollectionQuote` also accepts lists. Inline route types and explicitly named references keep their own scopes.

The [regression test](../tests/StableNamesTest.php) removes the first include in alphabetical order before parsing the RAML. In the eLife contract, removing `/annotations` leaves all 47 remaining operations and their shared types at the same paths. Review imports if a change removes the last source of a shared declaration or changes its constraints.

### DTO namespaces

A named object schema determines the DTO path wherever a `$ref` uses it. Dots, double underscores and slashes in the decoded schema name separate levels. For example, `apps.install` becomes `DTOs\Apps\Install`.

An inline object follows the route. A placeholder such as `{id}` becomes `ById`. The HTTP verb names the request DTO, and an inline response adds the status below that verb.

| Contract | PHP type relative to the SDK root |
| --- | --- |
| Inline body of `POST /v1/setup_intents` | `DTOs\V1\SetupIntents\Post` |
| Inline body of `POST /v1/setup_intents/{intent}` | `DTOs\V1\SetupIntents\ByIntent\Post` |
| Both Stripe operations return `#/components/schemas/setup_intent` | `DTOs\SetupIntent` |
| An inline `200` object on `GET /users/{id}` | `DTOs\Users\ById\Get\Response200` |

An equivalent [bundled record](COLLECTIONS.md#names-and-validation) can serve multiple routes from the root of `DTOs`. When a digest hides the source and different shapes share a title, the compiler first looks for a distinct enclosing schema. In Infobip, `DTOs\RecordingMetadata\CallRecording` keeps its namespace when `GET /callrouting/1/recordings` disappears. If the schema hierarchy cannot distinguish the records, the compiler uses the resource path. For example, `DTOs\People\Companies\BatchCreateRequest` and `DTOs\People\Persons\BatchCreateRequest` remain separate.

Equal inline representations share a declaration. A distinct second shape on the same operation uses its media subtype, such as `DTOs\Orders\Post\Xml`. A named reference retains its own path.

Nested inline objects follow the parent DTO and field name. An inline list item adds `Item`. If a field or item references a named schema, import that schema's DTO directly.

[Run the SDK](RUN_GENERATED_SDK.md) · [Migrate an existing SDK](MIGRATING.md)
