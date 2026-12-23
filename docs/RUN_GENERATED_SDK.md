# Run a generated SDK

## Connect once, choose an account per call

The generated SDK root owns the default connection for its resource classes. Each SDK has its own root. When accounts overlap in a worker, pass `connector:` instead of changing the default.

```php
use Example\Accounts\AccountsSDK;
use Example\Accounts\Api\UsersApi;
use SDKRuntime\Connector;

AccountsSDK::connect(new Connector('https://primary.example.test/v1', http_errors: true));
$other = new Connector('https://secondary.example.test/v1', http_errors: true);

$primary = UsersApi::getById(7);
$secondary = UsersApi::getById(7, connector: $other);
$primaryAgain = UsersApi::getById(7);
```

Every connector must enable `http_errors: true`. The SDK rejects a connector that could return a failure DTO as a successful result.

When the contract declares servers, inspect the generated `SERVERS` constant. For methods exposing `server:`, provide the corresponding connectors in the default connector's `servers:` array. An operation with its own server list may default to its first URL as a lookup key. Map that key to the intended connector, or explicitly select `server: null` to use the current connector. Each server can have its own credentials, timeout and transport.

## Configure named authentication

Use the **scheme names from the contract**. For an operation declaring a bearer scheme called `OAuth2`, configure a token or a token provider on the connector.

```php
use SDKClient\Authentication\{Bearer, Security};
use SDKRuntime\Connector;

$connector = new Connector(
    'https://api.example.test/v1',
    http_errors: true,
    security: new Security(['OAuth2' => new Bearer($token)]),
);
```

An API key uses `ApiKey::header('X-Key', $key)`, `ApiKey::query(...)` or `ApiKey::cookie(...)` under its own scheme name. A public operation explicitly suppresses inherited authentication. The [HTTP client](https://github.com/sdk-generator/sdk-client/tree/v0.2.0) manages credentials and token renewal. The generator emits the scheme and scope requirements.

Scope expressions use the original path arguments before URI encoding. When a placeholder has no path argument, the method asks for a separate value from the application. For example, `read:{team}:{subject}` with only `team` in the path adds `string $scopeSubject`. The application supplies the current identity. The [scope test](../tests/OAuthSecurityTest.php) exercises both a successful call and a mismatched scope.

## Inputs

- Pass a single plain scalar ID directly. For multiple or constrained placeholders, set the properties of the generated `Path` class.
- Set query parameters on the generated `Query` class. List properties use the collection declared on the property. Leave optional fields unset to omit them.
- Use the declared `Headers` and `Cookies` types. Required request headers can come from the connector. The runtime validates the effective values.
- Use the declared `body:` type. The operation supplies the content type. Where more than one request representation is supported, the generated `contentType:` enum selects the format. Match the body to that representation.
- For an optional nullable JSON body, omitting the argument sends no body. Passing `body: null` sends the four bytes `null`. A form DTO goes through form serialization. Binary uploads can use a PSR-7 stream.

## Responses and errors

A method returns its declared success type. The runtime chooses the exact status before a status range or `default`. A binary download can return a PSR-7 response. Read its body as a stream and close it when finished. A record stream can return a `Generator`. Consume it before disposing of the request context.

```php
use SDKRuntime\ApiException;
use SDKRuntime\Models\ValidationException;

try {
    $created = UsersApi::post($body);
} catch (ValidationException $error) {
    // Invalid outgoing data. No request was sent.
    throw $error;
} catch (ApiException $error) {
    $status = $error->response->getStatusCode();
    $problem = $error->error;
    // Inspect the declared error DTO when present.
    throw $error;
}
```

If a method declares `onResponse:`, pass a closure accepting `Psr\Http\Message\ResponseInterface`. It sees the final response before decoding, including error statuses. Read headers without consuming a non-seekable body. The method's PHPDoc points to generated header classes with `fromResponse()` where available.

See [the executable example](../ci/accounts.php) and [the operation tests](../tests/CompiledOperationsTest.php).
