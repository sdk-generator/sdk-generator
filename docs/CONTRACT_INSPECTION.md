# Inspect a contract before generating an SDK

Run `--inspect` from the SDK Generator 5 checkout to check a local contract against the PHP compiler for SDK Runtime 4. The command prints a JSON report. It creates no SDK directory and sends no API requests. `--dry-run` is an alias.

```sh
php bin/generate-sdk.php --inspect tests/fixtures/accounts-openapi31.json
php bin/generate-sdk.php --strict tests/fixtures/accounts-openapi31.json build/accounts 'Example\Accounts' example/accounts
```

When installed through Composer, use `php vendor/bin/generate-sdk.php`. Give each generation a new destination. The writer stages and checks the package before moving it into place.

## Read the result

| Field | What it tells you |
| --- | --- |
| `source`, `sourceSha256` | The input and the SHA-256 digest of the bytes inspected. |
| `normalized` | The reader built a contract from the input. |
| `generatable` | The compiler produced the package contents in memory. |
| `strictlyAccepted` | Compilation succeeded and the audit reported no errors. Warnings are allowed. |
| `status` | `supported` for a clean report, `partial` for diagnostics or a compilation failure after normalization, `unsupported` when normalization failed. |
| `diagnostics` | The issue code, severity, source, JSON Pointer, message and operation identifier when available. The empty pointer refers to the document root. |

The inspection process exits with `0` for strict acceptance, `1` for a contract that fails this check or an input error, and `2` for invalid command syntax. A report can be both `partial` and `strictlyAccepted`. For example, an importer can infer optional fields from saved requests and report that assumption as a warning.

`--strict` runs the compatibility audit and disables repairs. Ordinary generation applies known repairs and reports them on standard error. `--repair` makes that default explicit. A `repaired_defect` in the inspection report explains why a contract may generate successfully and still fail strict inspection. Use `--skip-unsupported` only when deliberately requesting a subset. Check every skipped operation on standard error. Neither flag combines with `--strict`.

## Check the generated behavior

- **Parameters** keep their location and serialization metadata. Inspect path, query, header and cookie declarations separately. A parameter using `content` supplies one representation. Supported JSON and text parameters have dedicated serialization rules.
- **Request bodies** carry the declared representations. Where an operation accepts multiple forms, choose the matching body and `contentType` argument. A form, a multipart body and a JSON object can describe different inputs.
- **Responses** use status and media type. For example, one `200` can yield a DTO for JSON, a string for textual CSV or a PSR-7 response for a binary download. HTTP bodyless responses keep the contract metadata and return no payload. Streaming records use `itemSchema` when declared.
- **Media choices** are reported under `media_choice`. The client matches a MIME type without its parameters. For several explicit versions of one response MIME type, the reader selects the latest. Incompatible schemas under an indistinguishable MIME type fail normalization. Review any alternative the compiler could not use.
- **Servers** can be defined at document, path or operation level. The most specific declaration wins. The application supplies the base URI and credentials through `SDKRuntime\Connector`. Supply a separate connector when an operation uses a different server.
- **Validation** follows the contract. Use `--validate-formats` during generation for supported format checks. Union constraints are automatic. The old `--union-schemas` switch is rejected.

Inspection checks the contract and generation in memory. A successful result still needs an installation test, representative requests and response fixtures.

## Check a local file graph

```sh
php bin/generate-sdk.php --inspect --resolve-local-references tests/fixtures/multifile-accounts/api.json
```

The report adds the dependency hashes and `bundleSha256`. Follow [local file references](FILE_REFERENCES.md) to set the permitted root and read diagnostics in imported files.

## Inspect from PHP

```php
use SDKGenerator\Generator\Diagnostics\DocumentInspector;

$report = (new DocumentInspector())->inspect(
    file_get_contents('api.yaml'),
    format: 'yaml',
    sourceName: 'api.yaml',
);

foreach ($report['diagnostics'] as $issue) {
    printf("%s %s#%s %s\n", $issue->severity, $issue->source, $issue->pointer, $issue->message);
}
```

Use `inspectFile()` for OpenAPI or Swagger with local file references. For RAML includes, pass the location of the root file as `path` to `inspect()`.

## Isolate an OpenAPI failure

The repository includes a more expensive command for OpenAPI and Swagger. It compiles each operation with its referenced schemas, then checks the complete contract separately.

```sh
php bin/check-openapi-acceptance.php tests/fixtures/accounts-openapi31.json > acceptance.json
```

Compare the isolated operation counts with `full.status`. An operation that compiles alone can still conflict with another declaration in the full SDK. Use `--sha256` with the expected root digest to pin an input during a replay.
