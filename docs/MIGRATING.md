# Migrating generated packages to SDK Generator 6

A generator upgrade affects new builds. Existing packages keep the PHP API and dependencies in their own releases.

| Built with | SDK Runtime | Reference |
| --- | --- | --- |
| SDK Generator 6 | `^5.0` | [Current examples](RUN_GENERATED_SDK.md) |
| SDK Generator 5.0.0 | `^4.0` | [5.0.0 guide](https://github.com/sdk-generator/sdk-generator/tree/v5.0.0/docs) |
| SDK Generator 4.0.0 | `^3.0` | [4.0.0 guide](https://github.com/sdk-generator/sdk-generator/tree/v4.0.0/docs) |

Pin the input contract and record its operation list. [Inspect](CONTRACT_INSPECTION.md) the same file with Generator 6. Review repairs and omissions, then generate into a new directory using the same namespace and Composer package name. Run `composer install` there. Generated packages also depend on SDK Client 0.2 and Typed Array 2.

## From Generator 5

The [Accounts example](COMPILER.md#build-the-accounts-example) still calls `UsersApi::getById()` and `UsersApi::post()`. Update the imports first. You can alias a query class to preserve the local name.

```diff
-use Example\Accounts\DTO\NewUser;
-use Example\Accounts\Query\GetUserQuery;
+use Example\Accounts\DTOs\NewUser;
+use Example\Accounts\Query\Users\ById\Get as GetUserQuery;
```

- **Class names.** Check [resource and parameter paths](COMPILER.md#how-names-are-assigned), [DTO namespaces](COMPILER.md#dto-namespaces) and [enum imports](COLLECTIONS.md#enum-names). Two fields with the same choices may use different enums. Use the property type declared by each SDK.
- **Fixed fields.** When a field becomes a [wire constant](COLLECTIONS.md#fixed-fields-and-unions), read the constant, for example `Card::OBJECT`, and remove assignments to the old property. The runtime supplies the literal when preparing the body.
- **Extra JSON fields.** A DTO can send back [undeclared response fields](COLLECTIONS.md#extra-response-fields). For updates, use the operation's declared request type. If you reuse a response, remove keys the destination should not receive.
- **Validation.** `Length` checks supported text, collection and object bounds. Review [validation limits](SUPPORTED_SCOPE.md) for array uniqueness, scalar item constraints and dependencies between fields. Plain object bodies can take `stdClass`.

Compare requests, success responses and typed errors before switching consumers. Publish a regenerated SDK with changed public names as a breaking update.

## From Generator 4

Apply the changes above and switch to the static SDK API.

| Generator 4 | Generator 6 |
| --- | --- |
| Instance client and resource lookup | Connect the SDK root once. Call static methods in `Api`. |
| `SDKGenerator\Runtime` configuration | `SDKRuntime\Connector`, including `http_errors: true`, plus SDK Client credentials. |
| Generated parameter constructors | Create the generated parameter class and set its public properties. Pass a plain path ID directly. |
| JSON DTO and form hierarchies | Mutable DTOs with attributes under [`DTOs`](COMPILER.md#dto-namespaces). The operation declares the format. |
| Response metadata stored on the client | Pass `onResponse:` on operations declaring supported response headers. |
| Separate preview targets and `--union-schemas` | One `generate-sdk.php` command. Union handling follows the contract. |
| Formatter and in-place output assumptions | Direct PHP emission into a new directory, with syntax checks before the rename. |

`--separate-inputs` remains an accepted no-op. Remove it from new invocations. The old `compile-sdk.php` preview and target selector are retired. Remove branch overrides used for preview builds.

```php
use Example\Accounts\AccountsSDK;
use Example\Accounts\Api\UsersApi;
use SDKRuntime\Connector;

AccountsSDK::connect(new Connector('https://api.example.test/v1', http_errors: true));
$user = UsersApi::getById(7);
```

Consumers should check the [behavioral limits](SUPPORTED_SCOPE.md), especially for unions, nullable response roots and inferred contracts. Generating a package locally leaves the previously published SDK unchanged.
