# SDK Generator roadmap

## Generated packages

- Once SDK Runtime ships wire constants and inferred discriminator maps, set the generated package's minimum runtime version to the first compatible release and verify a clean Composer install.

- Port the behavior tests that still use Runtime 3 transports, Guzzle, old configuration classes or removed facades in Casafari, Catastro, commercetools, Dog CEO, GoCardless, Infobip, Nager.Date, Stripe, TheMealDB and UDA. Keep the behavioral assertions. [Verifying generated sources](docs/CAPABILITIES.md#verify-the-local-sdks) alone cannot cover them.
- Review repairs and omissions for each contract before changing published SDKs. Compare consumer behavior as well as the method and path inventory. Start with the [migration guide](docs/MIGRATING.md).
- Check unrepresentable discriminator branches in commercetools and ambiguous alternatives in other contracts. Preserve field data when a base record is insufficient.
- Recover readable names for qualified schemas. Infobip defines four `StatusCodeResponse` components with opaque prefixes. The previous generator kept the qualifier in the namespace. Preserve reference identity and check different shapes sharing the same title before shortening or sharing names.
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
