# HTTP Archives (HAR)

Generate a PHP SDK from recorded HTTP traffic when an API has no published specification. Capture representative calls in the browser or a test session, review the export, and pass the HAR 1.2 file to SDK Generator 5.

```sh
php bin/generate-sdk.php --inspect tests/fixtures/library.har
php bin/generate-sdk.php --strict tests/fixtures/library.har build/books 'Example\Books' example/books
```

`HarArchive::toPostman()` reads `log.entries` and builds a collection in memory. The [Postman reader](POSTMAN.md) then infers the contract. Review the `har_inference` warnings in the [inspection report](CONTRACT_INSPECTION.md) for discarded requests and assumptions about the data. These warnings alone allow strict generation.

The fixture above generates `Example\Books\Api\BooksApi::getByBookId(3)`. Connect the SDK to your own server with `SDKRuntime\Connector`, set `http_errors: true` and configure the `bearerAuth` scheme. The returned `DTOs\BookEnvelope` exposes the book as `$envelope->data`.

## What is read

| In the archive | In the SDK |
| --- | --- |
| Pages, scripts, styles, images, fonts, media, CORS preflights (`OPTIONS`), calls that failed (status 0) | Left out (one warning with the count) |
| The host most calls went to, and hosts of the same site (`api.example.com`, `auth.example.com`) | The API. Calls to other sites (analytics, CDNs) are left out and listed in a warning |
| The path every call to that host starts with (`/api/v2`) | The server's base path |
| A path segment that is a number, a UUID, a long hexadecimal or a long mixed identifier (`/books/42`, `/customers/cus_9s6XKzkNRiz8i3`) | A path parameter named after the segment before it (`/books/{bookId}`), typed by the values seen |
| A word that changes between calls whose path is otherwise the same (`/breed/hound/images`, `/breed/beagle/images`) | A path parameter named after the segment before it (`{breed}`), unless the words are also used elsewhere in a path (`/breed/hound/images` and `/breed/hound/list` are two resources). Once a place holds such values, another word there that is used nowhere else is one too, and a value right after a value is the one below it (`/breed/{breed}/{subBreed}/images`) |
| A short number after a singular word that was also called on its own (`/image/random` and `/image/random/3`) | A `{count}` parameter |
| A short number right after a version that every call has (TheMealDB's test key: `/api/json/v1/1`) | Part of the base path |
| Every call of one method and path | One operation combines query keys, takes the first available request body and merges responses by status. A repeated query key in one call becomes a list |
| `Authorization: Bearer ...`, `Authorization: Basic ...` | Bearer or basic authentication |
| `X-API-Key`, `API-Key`, `X-Auth-Token`, `Ocp-Apim-Subscription-Key` headers | An API key in that header |
| Headers the client writes on its own (`Sec-*`, `Referer`, `Origin`, `User-Agent`, `Accept-*`, `Cookie`, caching and connection headers) | Omitted from the parameters. A warning identifies browser cookies |
| Any other header | An optional string header parameter |
| Request bodies: JSON, form, multipart (with files), XML or text | As in a Postman collection |
| Response bodies (base64 ones decoded) | The schema of each response, inferred from every answer with that status |

## Review the capture

A HAR can contain tokens, cookies and personal data. Prefer a sanitized export and keep it outside version control. The reader infers authentication schemes and parameter types. Your application supplies the credentials. Review the base URL and every literal route segment before sharing an SDK, especially when an API embeds a key in its URL.

## Limits

- Coverage is limited to observed calls, parameters and fields. Include representative error cases and optional parameters in the capture.
- An identifier that looks like a word (`/users/ana`) is a parameter only when the archive shows another one in its place (`/users/luis`); a single such call stays part of the path.
- WebSocket and server-sent event traffic is left out.
