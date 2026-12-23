# Migrating generated packages from 4.x

Generator 5 changes the public PHP API. The existing [4.0.0 guide](https://github.com/sdk-generator/sdk-generator/tree/v4.0.0/docs) applies to packages generated for Runtime 3.

1. Pin the current contract and record its operation list. Inspect the same file with Generator 5. Review repairs and omissions.
2. Generate into a new directory using the same namespace and Composer package name. Install its dependencies independently. Keep the existing package available for comparison.
3. Switch one consumer at a time. Compare requests and decoded responses, including failure statuses, before releasing the replacement as a breaking change.

| Previously | Generator 5 |
| --- | --- |
| Instance client and resource lookup | Connect the SDK root once. Call static methods in `Api`. |
| `SDKGenerator\Runtime` configuration | `SDKRuntime\Connector`, including `http_errors: true`, plus SDK Client credentials. |
| Generated parameter constructors | Create the generated parameter class and set its public properties. Pass a plain path ID directly. |
| JSON DTO and form hierarchies | Mutable DTOs with attributes under [`DTOs`](COMPILER.md#dto-namespaces). The operation declares the format. |
| Response metadata stored on the client | Pass `onResponse:` on operations declaring supported response headers. |
| Separate preview targets and `--union-schemas` | One `generate-sdk.php` command. Union handling follows the contract. |
| Formatter and in-place output assumptions | Direct PHP emission into a new directory, with syntax checks before the rename. |

`--separate-inputs` remains an accepted no-op. Remove it from new invocations. The old `compile-sdk.php` preview and target selector are retired. Composer resolves released SDK Runtime 4, SDK Client 0.2 and Typed Array 2. Remove branch overrides used for preview builds.

```php
use Example\Accounts\AccountsSDK;
use Example\Accounts\Api\UsersApi;
use SDKRuntime\Connector;

AccountsSDK::connect(new Connector('https://api.example.test/v1', http_errors: true));
$user = UsersApi::getById(7);
```

Consumers should check the [behavioral limits](SUPPORTED_SCOPE.md), especially for unions, nullable response roots and inferred contracts. Generating a package locally leaves the previously published SDK unchanged.
