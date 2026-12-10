# Flat query objects (v0.11.0 / runtime v0.8.0)


OpenAPI query parameters with `style: deepObject` and explicit `explode: true`
serialize an object such as `{ "city": "Madrid", "active": false }` as
`filter%5Bcity%5D=Madrid&filter%5Bactive%5D=false`. Parameter/property names and
values are encoded once. The same behavior applies to GET and POST.

The supported schema is a flat object with non-null string, integer, number or
boolean values and either explicit `additionalProperties: false` or a supported
scalar schema for additional properties. Inline objects generate operation-derived
DTOs; named local object schemas reuse their DTO; typed maps reuse Map classes.
String/integer backed enums and existing scalar validation rules are supported.

Using the `query-objects-openapi31.json` fixture with namespace `Example\DeepQuery`:

```php
use Example\DeepQuery\{DTOs, Params};

$items = $client->resource(\Example\DeepQuery\Resources\Items::class);
$items->get(new Params\Query\Items\Get(filter: new DTOs\Filter((object) ['city-name' => 'Madrid', 'active' => false])));

$items->post(
    new DTOs\Payload((object) ['filter' => 'json-body']),
    new Params\Query\Items\Post(
        filter: new DTOs\Filter((object) ['city-name' => 'Madrid']),
        body: new DTOs\Filter((object) ['city-name' => 'Barcelona']),
    ),
);
```

The POST sends query `body[city-name]=Barcelona&filter[city-name]=Madrid` (with
encoded brackets) and JSON body `{"filter":"json-body"}`. The query parameter
`body` is a property of the query class; the `$body` argument is the actual JSON
payload. A GET query named body never becomes a JSON body. Static facades
delegate to the same instance executor.

Method and parameter location are distinct: POST may carry query, headers and
body simultaneously, each as its own argument.

DTO JSON names and directional readOnly/writeOnly rules apply. Construction and
sending validate required properties, enums and supported constraints. Mutations
are checked again; null/absent outer parameters and empty maps are omitted, while
empty scalar strings produce explicit empty values.

Nested objects/arrays, null properties, unconstrained additional properties,
composition schemas, other locations/styles, and omitted/false explode are outside
this bounded slice. Empty/bracketed names and collisions between expanded keys
and explicit query parameters are rejected before transport. This does not define
a non-standard encoding for nested deepObject values.

Query allowReserved for supported shapes is added in [v0.27.0](RESERVED_QUERY.md), with explicit application pre-encoding and delimiter rules. Other locations and form-body encoding do not inherit this option.
