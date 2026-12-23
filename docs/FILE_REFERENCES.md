# Local file references

SDK Generator 5 reads OpenAPI and Swagger documents split into local JSON and YAML files when you enable `--resolve-local-references`. The [inspection report](CONTRACT_INSPECTION.md) identifies which files contributed to the generated SDK.

```sh
php bin/generate-sdk.php --strict --resolve-local-references \
  tests/fixtures/multifile-accounts/api.json build/accounts \
  'Example\AccountsSdk' example/accounts

php bin/generate-sdk.php --inspect --resolve-local-references api.yaml
php bin/check-openapi-acceptance.php api.yaml --resolve-local-references
```

References resolve relative to the file containing them, including nested JSON
Pointer fragments and URI-encoded filenames. JSON and YAML may be mixed.
Pass `--reference-root` to allow a shared parent directory.

```sh
php bin/generate-sdk.php --inspect --resolve-local-references \
  --reference-root=/workspace/specifications /workspace/specifications/api/root.yaml
```

The default reference root is the canonical root file's directory. Only readable
regular `.json`, `.yaml` and `.yml` files within that root are opened. Canonical
paths and symlinks are checked. The loader rejects HTTP(S) references, URI
streams, absolute references and queries. The default limits are 64 documents,
2 MiB per file and 16 MiB in total.

```php
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;

$contract = (new Source())->read(
    'api/root.yaml',
    strict: true,
    resolveLocal: true,
    referenceRoot: __DIR__,
);
(new Compiler('Example\\Accounts', 'example/accounts'))->write($contract, 'build/accounts');
```

For inspection, use `DocumentInspector::inspectFile()`. To audit and analyze the same
snapshot, pass the result of `LocalFileBundler::bundle()` to `inspectBundle()` and
`OpenApiAcceptanceAnalyzer::analyzeBundle()`. Pass the original OpenAPI document
directly when an Insomnia design refers to an external file. RAML has its own
[include rules](RAML.md).

## Representation and provenance

A root model such as `User: {$ref: './models/User.yaml'}` retains the public `User`
name. The schema file may contain a concrete supported schema or a pure `$ref`
alias chain. Schema references remain symbolic when recursive; cycles consisting
only of aliases are errors. Different imported schemas sharing a leaf name receive
distinct stable names; public root aliases disambiguate intended public identities.

Supported external HTTP fragments are parameters, request bodies, responses,
header metadata and OAS 3.1 Path Items. Existing sibling rules and strict HTTP
validation still apply after bundling. Root aliases with extra schema siblings,
multiple public root names for one target, unsupported schema resource scopes,
custom/mixed dialects and ambiguous contexts fail explicitly.

Multi-document discriminators currently require explicit mapping. HTTP objects
inside another complete OpenAPI/Swagger document are not imported: their server
and security namespaces require separate work. Compatible complete API documents
may supply supported schema fragments. External Path Items in Swagger/OAS 3.0,
network references, anchors, dynamic references and other unsupported categories
are outside this loader's scope.

Successful inspection and acceptance reports preserve the root hash and list all
canonical source hashes. `bundleSha256` fingerprints the serialized JSON of the bundle. Diagnostics identify original files and JSON
Pointers, with qualified imported reference chains. The report uses a root diagnostic when the reader or compiler cannot identify a narrower location.

The acceptance CLI uses `--sha256` to check the original root before dependency
reads. The dependency manifest records all additional source snapshots. Inspection
writes no output files. Generation stages the package next to the requested new
directory. The resulting Composer package
runs independently of these source documents and the generator itself.
