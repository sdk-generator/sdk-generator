# SDK Generator roadmap

## Generated packages

- Once SDK Runtime ships dynamic DTO properties, wire constants and inferred discriminator maps, set the generated package's minimum runtime version to the first compatible release and verify a clean Composer install.
- Check shared anonymous enums when splitting contracts into halves. Compare by field name, backing type and values, including list items.
- Extend collision coverage to normalized operation IDs and URLs that normalize to the same PHP name. Verify changes in consumer signatures separately from HTTP behavior.
- Review the [operation gaps](docs/OPERATION_COVERAGE.md) and source repairs before changing published SDKs. Compare incoming and local-only routes before updating each contract. Compare consumer behavior as well as the method and path inventory. Start with the [migration guide](docs/MIGRATING.md).
- Keep Mollie Postman as a separate test source. Before switching SDK inputs, check the nullable terminal description and the 17 Postman-only routes against current service responses. See the [contract comparison](docs/OPERATION_COVERAGE.md).
- Check unrepresentable discriminator branches in commercetools and ambiguous alternatives in other contracts. Preserve field data when a base record is insufficient.
- Document integration requirements for constrained scalar collection elements, cross-field assertions, nullable response roots and overlapping numeric unions. Verify cases with both scalar and object alternatives.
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
