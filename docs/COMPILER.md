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

Repeated references in RAML JSON schemas are grouped before assigning PHP names. If different shapes compete for a name, the reader can distinguish them by their structure. The [regression test](../tests/StableNamesTest.php) removes a resource and reorders the survivors. This protects the reproduced [eLife case](https://github.com/sdk-generator/elife-sdk/pull/6). Review changes that introduce a new naming collision, change the schema or alter sharing between operations.

[Run the SDK](RUN_GENERATED_SDK.md) · [Migrate from 4.x](MIGRATING.md)
