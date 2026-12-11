# JSON Schema rules

The generator emits existing declarative validation metadata and native PHP types.
The shared runtime reuses maintained opis/json-schema ^2.6.1 for numeric bounds,
multipleOf, JSON equality, uniqueItems, property counts and const. Guzzle remains
responsible for HTTP; no new DTO/transport/result wrapper is generated.

## Dialects and supported rules

- Swagger 2.0 and OpenAPI 3.0 exclusiveMinimum/exclusiveMaximum are booleans tied
  to minimum/maximum. True becomes a numeric exclusive bound; false retains the
  inclusive limit. A true flag without its limit fails normalization.
- OpenAPI 3.1 exclusive bounds are numbers. Booleans are rejected in that dialect.
- multipleOf must be a finite positive number. Exclusive bounds must be finite;
  property/item counts must be nonnegative integers. Inapplicable types fail.
- minProperties/maxProperties apply to DTOs and typed maps. Directional validation
  counts the fields that will be serialized, including present null values and
  excluding fields filtered by readOnly/writeOnly. Supported object allOf branches
  intersect their count bounds against the same whole object.
- uniqueItems compares JSON values, including numeric equality (1 equals 1.0),
  object key-order independence and distinctions among false, zero and strings.
- OpenAPI 3.1 `const` validates a present value, including null. Optional values
  can be omitted. Object and array constants use an embedded JSON Schema rule.

Native string/integer enums retain only cases satisfying their numeric rules.
An enum with no valid cases is diagnosed rather than producing a misleading API.
Existing PHP numeric representations and precision limits still apply.

## Validation boundaries

DTOs and maps check supported values on construction and assignment. Use
`validateForRequest()` or `validateForResponse()` to check nested changes and
the corresponding direction. Field lists share collection classes with matching
item rules. Their owning fields retain list-specific size and uniqueness rules.

Native request bodies are checked against the operation's rules before transport.
Responses are hydrated tolerantly. A generated root typed list carries its own
`minItems`, `maxItems` and `uniqueItems` when the contract declares them. These
rules apply to new values and collection mutations, and `validateContents()`
checks a received list explicitly. Root scalar response rules remain operation
metadata. A response incompatible with the selected PHP type fails hydration.

Unicode length validation already counted code points through UTF-8 PCRE. Tests
verify astral characters, newlines and combining sequences: a combined grapheme
can have several code points, while a multibyte character can have only one.

## Verification and limits

JSON/YAML, OpenAPI 3.0/3.1 and Swagger boolean-bound normalization, map/model counts,
scalar responses, constrained enums and mutations have regression coverage. The
35th independently installed SDK passes PHPStan maximum and actual HTTP requests
cover valid/invalid decimal responses, unique arrays, request/query constraints,
property counts, readOnly fields and Unicode. Publication runs the same consumer.

The [supported scope](SUPPORTED_SCOPE.md) describes the schema features that
generation can execute. Format annotations become assertions with `--validate-formats`.
The runtime evaluates generated rules without fetching API schema references.
