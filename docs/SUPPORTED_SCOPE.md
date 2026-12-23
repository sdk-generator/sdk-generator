# Supported scope and boundaries

Use [inspection](CONTRACT_INSPECTION.md) on the exact contract you intend to ship. Strict mode is a reader and compiler check. An inferred type, a warning or a successful build still needs a consumer test.

| Area | Supported behavior | Review before shipping |
| --- | --- | --- |
| Contracts | OpenAPI 3.x, Swagger 2, RAML 0.8 and 1.0, Postman, Insomnia v5 and HAR | Support varies by feature and dialect. Inferred examples do not describe all possible values. |
| References | Local pointers and opt-in local OpenAPI or Swagger file graphs | Remote and dynamic references, arbitrary anchor resolution and recursive aliases without an object boundary remain limited. |
| Records | Typed properties, aliases, backed enums, lists, maps, additional properties, supported intersections and discriminated alternatives | Ambiguous unions can lose precision. A PHP union cannot enforce every JSON Schema exclusivity rule, for example `integer` versus `number`. Inspect repairs when the reader drops a discriminator. |
| Constraints | Native type checks, outgoing attributes and residual DTO schema checks | Item types alone cannot enforce every constraint on individual scalar elements. Test root constraints, conditionals and unions explicitly. |
| Requests | Separate path, query, header, cookie and body arguments. Supported styles include repeated, CSV, delimited, deep-object, label and matrix values. | Verify mixed encodings, paths with embedded placeholders, multipart field metadata and alternatives with different body schemas. |
| Responses | Explicit statuses, ranges, fallback, declared media alternatives, PSR-7 downloads, record streams and callbacks for supported headers | Nullable response roots can be `mixed`. Unsupported header shapes may require direct PSR-7 access. When the same MIME type has multiple versions, read the reported selection. |
| XML and other formats | The SDK Client serializer handles the supported message format. SDK Runtime hydrates the requested type. | Arbitrary XML binding, schema-specific namespaces, SOAP envelopes and full WSDL/XSD generation are outside this release. |
| Security | Named scheme alternatives, operation scopes and connector-specific credentials | Configure grants, providers, trust boundaries and server connectors in the application. Check import warnings about unrepresentable schemes. |
| Operations | Synchronous HTTP calls to explicit endpoints | Callbacks, inbound webhooks, GraphQL schema compilation and event-driven clients require separate handling. |

## Regeneration

Compare the operation inventory, generated PHP surface, request targets, body bytes, error types and authentication behavior. The [25-package comparison](COMPARISON.md) checks coverage and determinism with selected integration tests. It cannot certify business behavior for every endpoint.

[Open work](../pendientes.md) · [Migration](MIGRATING.md)
