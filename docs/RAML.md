# RAML

SDK Generator 5 reads RAML 1.0 and 0.8. Pass the root file to the generator. The reader accepts a RAML 1.0 **Extension** or **Overlay** and applies its nodes to the API it `extends`.

```sh
php bin/generate-sdk.php --inspect tests/fixtures/raml-library/api.raml
php bin/generate-sdk.php --strict tests/fixtures/raml-library/api.raml build/library 'Example\Library' example/library
```

The first line identifies the dialect, for example `#%RAML 1.0`. `RamlDocument::toOpenApi()` converts the input to an OpenAPI 3.1 document in memory. The [inspection report](CONTRACT_INSPECTION.md) lists assumptions as `raml_conversion` warnings. Check these before using the package. An unsupported authentication scheme can produce a warning even when strict generation succeeds.

## Files

- `!include` reads a file **next to the document** (in its folder or below it, never outside it, never from the network). A `.raml`, `.yaml` or `.yml` file is read as YAML (its own includes relative to it); any other file (a JSON schema, an XSD, a Markdown text) as text. `schema.xsd#Element` reads the whole file.
- `uses` reads a library. Its types keep their names (`shapes.Book` is `Book`) unless another type already has that name, then the alias goes in front (`ShapesBook`). A trait or resource type from a library keeps naming that library's types as it does (`typ.Book`).
- A fragment indented under its `#%RAML 1.0 DocumentationItem` line is read as if it were not, as RAML tools do.

## What maps to what

| In RAML | In the SDK |
| --- | --- |
| `title`, `version`, `description` | API title (and so the default namespace), version and description |
| `baseUri` with `{version}` | The server, with the version filled in. Other `{placeholders}` are server variables, with `baseUriParameters`' `default` (or first `enum` value). No `baseUri`: pass `--server=https://host` |
| `protocols: [HTTP, HTTPS]` | HTTPS |
| Nested resources (`/books`, `/{bookId}`) | Paths (`/books/{bookId}`); `{mediaTypeExtension}` is dropped |
| `uriParameters`, `queryParameters`, `headers` | Path, query and header parameters. A placeholder no resource declares is a required string |
| `queryString` | One query parameter per property of its type |
| `body` with media types, or without (the root `mediaType`) | The request body or the response's content per media type |
| Form bodies (`formParameters` in 0.8, a type in 1.0) | A form (`application/x-www-form-urlencoded`) or multipart form |
| `responses` with `headers` and `body` | One response per status code; no responses is a `200` with no body |
| `traits` (`is: [pageable: {maxSize: 100}]`) | Applied to the method before the conversion, on the resource or the method; the method's own keys win |
| `resourceTypes` (`type: collection`) | Applied to the resource, with its own type if it has one; `post?:` applies only if the resource has a `post` |
| `<<resourcePathName \| !singularize \| !uppercamelcase>>` | Filled in, with every RAML function (`!singularize`, `!pluralize`, `!uppercase`, `!lowercase`, `!lowercamelcase`, `!uppercamelcase`, `!lowerunderscorecase`, `!upperunderscorecase`, `!lowerhyphencase`, `!upperhyphencase`). A parameter alone (`<<example>>`) can be a map |
| `securitySchemes`: `OAuth 2.0` | OAuth 2.0 with the flows its grants describe (`authorization_code`, `client_credentials`, `password`, `implicit`); no usable grant: a bearer token you supply |
| `Basic Authentication` | HTTP basic |
| `Pass Through` or `x-...` described by one header or one query parameter | An API key in that header or parameter (`Authorization` is a bearer token) |
| `OAuth 1.0`, `Digest Authentication`, anything else | No OpenAPI equivalent: the operations are generated without it (warning) |
| `securedBy` on the API, a resource or a method (`[oauth: {scopes: [read]}, null]`) | The security of the operation; `null` allows anonymous calls |
| Annotations (`(name):`) and examples | Ignored |

## Types

| RAML | JSON Schema |
| --- | --- |
| `string`, `number`, `integer`, `boolean` | The same; `format: int32`/`int64` (and `int8`, `int16`, `int`, `long`) is an integer of that size |
| `date-only`, `datetime` | A string with `format: date` / `date-time`; `time-only` and `datetime-only` are strings |
| `file` | A binary string |
| `nil`, `any` | `null`, any value |
| A named type (`Book`) | A component, `$ref` to it |
| `Book[]`, `(Cat \| Dog)[]` | An array of it |
| `string \| nil`, `string?`, `Book \| nil` | Nullable |
| `Cat \| Dog` | `anyOf`; scalars of different types are one schema with several types |
| `type: Parent` with `properties` | The reader combines parent and child schemas. The generated DTO includes the inherited fields. A narrowed property uses the subtype declaration |
| `type: [Number1, Number2]` of scalars | One scalar with the facets of both |
| `properties` | A property is **required** unless its name ends in `?` or it says `required: false` (RAML 1.0). A `/regex/` property is any other key |
| Facets (`minLength`, `maxLength`, `pattern`, `minimum`, `maximum`, `multipleOf`, `enum`, `default`, `minItems`, `maxItems`, `uniqueItems`, `minProperties`, `maxProperties`, `additionalProperties: false`) | The same keywords |
| A JSON schema (inline string or `!include`d), as RAML 0.8 and many 1.0 documents write them | Kept as it is. Its `definitions` become components (a `reviewer` definition is `Reviewer`); draft 3's `required: true` on a property goes to its object's `required` list |
| `$ref` to a place inside a JSON schema (`#/definitions/person`, `#/properties/content/items`, eLife's `#/allOf/1/properties/content/items`), also of another included schema | That schema as a component, named after its `title`, else its definition or property (`content` is `Content`); one schema reached from several files is one [shared component](COMPILER.md#how-names-are-assigned). A plain scalar reference and its equivalent inline declaration compare equally. Named enums keep their identity |
| draft-04 `dependencies` (`{"card": ["cvc"]}`), tuple `items` of one schema | `dependentRequired`; a list of that schema |
| `discriminator: kind` on a type, `discriminatorValue: cat` on the types that inherit from it | An OpenAPI `discriminator` on the parent with a mapping to every descendant (its `discriminatorValue`, else its type name), so the SDK reads each object as its subtype. A subtype that redeclares a parent's property identically (commercetools) keeps inheriting |
| Several versions of one vendor media type (`application/vnd.elife.collection+json; version=1` and `version=2`) | The reader selects the latest response version and reports the choice. The generated operation can send the selected version in `Accept` |
| An XML schema | An XSD is treated as text. A RAML object explicitly declared under `application/xml` can produce a typed DTO |

## RAML 0.8

- `schemas` are named types (usually JSON schemas); `traits`, `resourceTypes` and `securitySchemes` can be lists of one-entry maps.
- Named parameters are optional unless they say `required: true` (path parameters are always required); `repeat: true` is a list; `type: date` is a date.

## Limits

- An XSD does not supply PHP classes. Declare a RAML object for structured XML. SDK Runtime 4 uses the same DTO type for XML and JSON when they reference that object.
- A remote `!include` produces a warning. Save the file under the root document directory and use a local relative path.
- Review multiple versions and incompatible declarations in the inspection report. Reused schemas retain their references. Two different shapes with the same proposed component name receive distinct names.

## Historical RAML 1.0 compatibility run with Generator 4

On 2026-12-11, both generator 4.0.0 and commit `db2d645` passed strict inspection for **387 of 392** API documents, with identical outcomes per file. Three accepted documents had a partial support status. The replay used PHP 8.4.28 and local copies of the [pinned TCK manifest](https://github.com/raml-org/raml-tck/blob/8ec776d0c9c8afeaa1293807de390e32ad6e909f/manifest.json) and fixtures. It selected entries under `tests/raml-1.0/` with filenames starting with `valid`, a `.raml` extension and the `#%RAML 1.0` document header. The earlier changelog records a 532-document run without a saved selection.

In that run, four documents declared typed success bodies only in XML or `text/plain`. The fifth, `Types/complex-example-02/valid.raml`, repeated `PATCH` in an enum. These figures describe the older compiler.
