# SDK Generator roadmap

## Generated packages

- Once SDK Runtime ships wire constants and inferred discriminator maps, set the generated package's minimum runtime version to the first compatible release and verify a clean Composer install.

- Stabilize numeric suffixes for enums with the same field name and different values. Removing `POST /v1/setup_intents` can rename the enum for `DTOs\V1\Sources\Post::$usage` from `Usage2` to `Usage`. Removing `GET /annotations` can change `UseDate2` in eLife. Also check Casafari, DeepL, Floorfy, Infobip and Marketo.
- Check path parameters against `UriParams::resolve()` before removing redundant `Required` attributes. Keep constraints such as minimum length. Give groups with the same field names but different constraints readable names instead of hash suffixes. Review long operation-derived query names in UDA.
- Review repairs and omissions for each contract before changing published SDKs. Compare consumer behavior as well as the method and path inventory. Start with the [migration guide](docs/MIGRATING.md).
- Check unrepresentable discriminator branches in commercetools and ambiguous alternatives in other contracts. Preserve field data when a base record is insufficient.
- Check numeric suffixes for distinct schemas with the same title when a component disappears. Keep different shapes and polymorphic targets separate.
- Extend regeneration tests for additional collisions between inline enums, shared query groups and names derived from operation IDs.
- Complete outgoing checks for constrained scalar collection elements, root schema assertions, nullable response roots and overlapping numeric unions. Verify cases with both scalar and object alternatives.
- Exercise complex response headers, multipart part metadata, mixed encodings and paths where a variable is embedded in literal text. Complete named server selection for OpenAPI 3.2.
- Preserve the procedure for rebuilding the merged SendGrid document. Track the source of each correction in the SDK that owns its contract.

## Readers

- Extend coverage for remote and dynamic references, anchors, nested schema resources and conditional JSON Schema assertions.
- WSDL and XSD need request, response and SOAP Fault examples against a local service.
- GraphQL needs a schema plus operation documents, independent variables for operations on the same path and preservation of partial data together with errors.
- Assess API Blueprint, AsyncAPI, gRPC, Insomnia v4 and Bruno against concrete inputs before committing to additional readers.

## Evidence

Keep recipes, samples and reproduction details in [SDK Benchmark](https://github.com/sdk-generator/sdk-benchmark). Expand the [measured cases](docs/COMPARISON.md) to additional generated calls and revisit comparative PHPStan coverage for OpenAPI Generator and Fern.

[Supported scope](docs/SUPPORTED_SCOPE.md) · [Change log](CHANGELOG.md) · [Release process](RELEASING.md)
