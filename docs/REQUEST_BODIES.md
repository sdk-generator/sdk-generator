# JSON request bodies


JSON bodies may be DTOs, maps, typed collections, native arrays, primitive values
or null. Local named array schemas and their alias chains reuse the same array
or collection representation used by inline schemas. Scalar aliases keep native
PHP signatures. Existing forms and multipart retain their supported DTO shapes.

Body presence is independent of its value. For an optional direct body, calling
`post()` omits the body and Content-Type; `post(null)` sends JSON `null` only if
the schema permits it. The runtime checks body presence, nullability and rules
declared on native bodies before transport. A typed DTO checks its supported
field rules when it receives values. Call `validateForRequest()` to recheck the
DTO, including required fields, nested values and mutations. Static facades
retain the same presence and nullability behavior.

A query parameter named `body` stays separate from the actual request body.
Path/query/header/cookie parameters reuse existing mapping. Request-direction
serialization filters readOnly fields and retains JSON names through the existing
Serializer, DTO, Map and TypedArray runtime classes. Declared JSON and +json media
types are retained; all HTTP execution still uses the shared Guzzle/PSR transport.

The generated method passes the body to `executeInputs(..., body: $body)`; a body
the caller left out stays `Omitted::Value` and is not sent. The `requestBody`
operation metadata describes its media type and rules.

For text or binary request bodies, see [raw media](RAW_MEDIA.md). The generator
picks a supported request representation from the contract. The [supported scope](SUPPORTED_SCOPE.md)
describes the limits on composition and request representations.
