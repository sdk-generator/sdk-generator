# Public API — deterministic route namespaces

The URL defines PHP namespaces; the HTTP method defines the PHP method name.
There is no separate group-name inference or hash suffix in API/parameter names.

## Mapping

| Contract endpoint | PHP facade |
| --- | --- |
| GET /users | NombreSDK\Users::get() |
| GET /users/{id} | NombreSDK\Users::getById(int $id) |
| DELETE /users/{id} | NombreSDK\Users::deleteById(int $id) |
| GET /v1/facturas with filters | NombreSDK\V1\Facturas::get(?Params\Query\V1\Facturas\Get $query = null) |
| POST /v1/facturas with an existing body schema | NombreSDK\V1\Facturas::post(DTOs\Factura $body) |
| POST /v1/facturas with query and body | NombreSDK\V1\Facturas::post(DTOs\Factura $body, ?Params\Query\V1\Facturas\Post $query = null) |
| GET /users/{id}/orders | NombreSDK\Users\ById\Orders::get(int $id) |
| GET /users/{id}/orders/{order_id} | NombreSDK\Users\ById\Orders::getByOrderId(PathParams\Users\ById\Orders\ByOrderId $identifier) |

Query, header and cookie classes follow the full route tree, including `ById` for terminal identifiers, and end with the operation verb. A group is omitted when the operation has no parameters in that location. More than one path identifier is represented by a `PathParams` object. Scalar identifier types follow the contract's schema.

Arguments appear in this order: identifier, body, query, headers, cookies, including only arguments relevant to the operation. Query, headers and cookies can be omitted when their contract parameters are optional. A group containing required parameters must be supplied, even though its PHP argument defaults to null. See [locations, required groups and call examples](SEPARATE_INPUTS.md).

Generator 4.x emits separate inputs. Passing `--legacy-inputs` stops generation with an error. Existing command lines can still include `--separate-inputs`.

## Source structure

For the sample API:

~~~text
src/
  ExampleAccountsSDK.php           abstract SDK root named from info.title
  Client.php                       reusable connection, shared executor
  Configuration.php
  Users.php                        static facade: getById, post
  Resources/Users.php              instance methods for independent connections
  Params/Query/Users/ById/Get.php   GET /users/{id} query parameters
  DTOs/NewUser.php                 referenced OpenAPI body schema
  DTOs/User.php                    referenced OpenAPI response schema
  DTOs/Users/Patch.php             operation-specific inline JSON PATCH body
  Responses/Users/Post.php         operation-specific inline POST response
  Collections/...                  typed-array lists, in the path of their item
  Enums/RoleEnum.php               one backed enum per type and set of values (see ENUMS.md)
  Enums/Status/CreditNoteEnum.php  an enum whose name others share, in the folder of that name
~~~

Each URL literal becomes one PascalCase directory/class segment.
An intermediate URL placeholder becomes By{placeholder} in the namespace;
a terminal placeholder becomes By{placeholder} in the function name.
Existing named OpenAPI schemas preserve their declared or inferred model
hierarchy under DTOs, rather than being duplicated per operation.
Inline JSON object bodies are named after the route and verb under `DTOs`. Inline URL-encoded bodies use `Bodies/Form`; named schemas referenced by either media type reuse their schema DTO.
Inline JSON object responses use `Responses`, also by route and verb; an
operation's error envelope is under `Responses/Errors` by path, verb and status. An error body that two or more
operations declare identically for the same status is one class, `Responses/Errors/Status401Response` (a second,
different shared body of that status is `Status401Variant2Response`): a typed 401 is caught with one class. A body
only one operation declares, or that differs even by a description, keeps the class named after its operation.
Named object schemas, inline JSON bodies and JSON responses extend the runtime `DTO` base. Inline forms extend `FormBody`, while parameter groups extend their location-specific `Param` base.

The generated static facade delegates to its corresponding instance
Resource; the Resource extends generated Client and delegates to
sdk-runtime for validation, middleware, authentication, HTTP execution,
error handling and response hydration.

## Example

~~~php
use Example\AccountsSdk\Configuration;
use Example\AccountsSdk\ExampleAccountsSDK;
use Example\AccountsSdk\Users;
use Example\AccountsSdk\Params\Query\Users\ById\Get as UserFilters;
use Example\AccountsSdk\DTOs\NewUser;

$config = new Configuration();
$config->baseUrl = 'https://api.example.test/v1';
ExampleAccountsSDK::configure($config);

$query = new UserFilters(verbose: false);
$user = Users::getById(88, query: $query);

$body = new NewUser();
$body->name = 'Grace';
$created = Users::post($body);
~~~

With several active connections, construct independent Client objects and
use Client::resource(Resources\Users::class)->getById(...) instead.

## Collision policy

Reserved generated infrastructure class names cannot be used by endpoint
classes. Routes that transliterate to identical case-insensitive PHP class
paths or method names raise explicit generation errors. We do not silently
append numeric suffixes or hashes to hide a collision. DTO class names are
owned by their source schema; the route is not permitted to rename a named
schema referred to elsewhere in the document.

This naming policy is tested against the 46 Casafari operations and the
Accounts and Catalog fixtures (Swagger 2.0, OpenAPI 3.0 and 3.1).

### Schema names that PHP reserves

PHP has no class called `Default` or `List`. When the last segment of a DTO's schema name is a
reserved word, its class takes a suffix: the singular of its category folder at the top level
(`DTOs\List` becomes `DTOs\ListDTO`), and the singular of the folder that holds it below that
(`DTOs\Assets\List` becomes `DTOs\Assets\ListAsset`, `Categories` gives `ListCategory`; `Status`
and `Address` are kept). Enums need none of this: every enum name ends in `Enum` (`Enums\DefaultEnum`). The singular is the one the
resource names already use. The rule fixes the suffix, so the same document always gives the same
names: no number, no hash. A rename
that lands on the name of another schema is the explicit collision error above. Only the PHP
class name changes; JSON names and enum values do not.

Every rename is a `renamed_reserved_class` warning at the schema, in `--inspect` and on stderr.
An alias of a native type (a boolean enum called `Default`) has no class, so nothing is renamed
or reported. A composition wrapper (`OneOfList`) is already prefixed and keeps its name. A
folder that is a reserved word is still refused.


## Validation, formatting and external API smoke

Call `DTO::validateForRequest()` or `DTO::validateForResponse()` to check a model
and its nested values in the corresponding direction. Request serialization
filters read-only fields. Response validation excludes write-only fields.
Native bodies have operation-level checks, and root typed response collections
expose `validateContents()` for an explicit check.

The CLI formats the generated `src` tree with `@PSR12` (plus array indentation and no blank lines inside braces) automatically and
does not include PHP-CS-Fixer as a generated-package dependency.

CI validates the original complete public FakeRESTApi OpenAPI 3.0.1 document
from https://fakerestapi.azurewebsites.net/swagger/v1/swagger.json, installs
the generated Composer package independently and uses its real Guzzle-backed
runtime for two public GET endpoints and one public POST endpoint. Casafari generation and its 46
operations are tested offline, without credentials. Wider OpenAPI dialect
coverage remains governed by docs/SUPPORTED_SCOPE.md.

Generated SDKs depend on the stable `sdk-generator/sdk-runtime` constraint
`^0.3.1`, published after the directional DTO consolidation.
Run a real authenticated Casafari smoke before migrating production consumers.
