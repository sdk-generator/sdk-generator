# Separate operation inputs

Body, query, header and cookie arguments are always separate, both in the CLI and in `PhpExecutableEmitter`. Regenerating an SDK that used combined parameter objects (`GetParams`/`PostParams`, generator 3.x with `--legacy-inputs`) changes its call signatures, so migrate its callers explicitly (see [migrating from combined inputs](#migrating-from-combined-inputs)).

```sh
php bin/generate-sdk.php contract.json output StripeSDK example/stripe-sdk
```

`--legacy-inputs` was removed in 4.0.0: it stops generation with an error. `--separate-inputs` is still accepted and does nothing.

## Where generated objects live

Schema identity and operation parameters have different naming rules. A reusable object schema keeps its path under `DTOs`, whether an operation uses it in a request or a response. An operation that references that schema reuses its class; it does not create another copy under its route.

Paths below are relative to the generated SDK. Replace `<route>` with the normalized route segments, `<Verb>` with `Get`, `Post`, etc., and `<schema hierarchy>` with the schema's normalized name hierarchy.

| Contract declaration | Generated path | Example |
| --- | --- | --- |
| Reusable object schema, referenced with `$ref` | `src/DTOs/<schema hierarchy>.php` | Schema `User` becomes `src/DTOs/User.php`; `Accounts.User` becomes `src/DTOs/Accounts/User.php`. |
| Inline JSON body with no referenced schema | `src/DTOs/<route>/<Verb>.php` | Inline body of `POST /v1/users` becomes `src/DTOs/V1/Users/Post.php`. |
| Inline URL-encoded form body | `src/Bodies/Form/<route>/<Verb>.php` | Inline form of `POST /v1/customers` becomes `src/Bodies/Form/V1/Customers/Post.php`. |
| Query parameter group | `src/Params/Query/<route>/<Verb>.php` | Query of `GET /v1/users` becomes `src/Params/Query/V1/Users/Get.php`. |
| Header parameter group | `src/Headers/<route>/<Verb>.php` | Headers of `POST /v1/users` become `src/Headers/V1/Users/Post.php`. |
| Cookie parameter group | `src/Params/Cookie/<route>/<Verb>.php` | Cookies of `POST /v1/users` become `src/Params/Cookie/V1/Users/Post.php`. |
| Path parameter group, when a scalar identifier is insufficient | Existing `src/PathParams/<route>.php` | Two path parameters use a typed group; a single scalar path parameter stays a method argument. |

The schema hierarchy comes from the source schema identifier, not the endpoint URL or the literal `components/schemas` prefix. See [SDK design and naming](SDK_DESIGN.md) for normalization rules. Reusing the same `$ref` across endpoints shares one DTO. Separate inline declarations have their own operation identity; name a shared schema and reference it when the contract intends reuse. Equal-looking inline shapes alone do not declare a shared model.

The operation verb appears in query, header and cookie class names because GET and POST on the same route can declare different parameters. A group and its method argument are generated only when that operation declares parameters in that location.

Object schemas with no fields, typed additional properties or validation metadata use PHP's `\stdClass` wherever a value is needed. The SDK preserves JSON `{}` as an object, including in properties, collection items and decoded responses. See [empty objects](EMPTY_OBJECTS.md).

Fields and validation are shared by `Model`. JSON DTOs add hydration and JSON interfaces. Query, header and cookie objects extend `Param` through `QueryParams`, `Headers` and `CookieParams`. Inline form bodies extend `FormBody`. Existing collections retain their native collection inheritance and validation. A referenced form body also keeps its schema DTO; the operation's media type and encoding metadata determine how it travels on the wire. See [forms and multipart](FORMS.md).

## Property names and path parameters

Properties are named like their field on the wire, reserved words included (`$object`, `$private`, `$list`, `$empty`). A wire name that cannot be a PHP identifier (`X-Mode`, `display-name`, `rq.includeBusinessTypes`, `2fa`) gives the closest identifier and keeps its name in a `Wire` attribute; nothing else maps names:

```php
final class Get extends \SDKGenerator\Runtime\Headers
{
    #[\SDKGenerator\Runtime\Wire('X-Mode')]
    public ?string $XMode;
    // ...
}

new Headers\Items\Get(XMode: 'fast');   // sent as "X-Mode: fast"
```

A route with several path parameters gets a `PathParams` class (it extends `\SDKGenerator\Runtime\PathParams`) with a constructor of named arguments, like the query, header and cookie classes:

```php
$bank = $client->resource(\StripeSDK\Resources\V1\Accounts\ByAccount\BankAccounts::class)->getById(
    new \StripeSDK\PathParams\V1\Accounts\ByAccount\BankAccounts\ById(account: 'acct_1', id: 'ba_1'),
);
```

No generated class declares `OPERATION_FIELDS`: each class holds one location, so its properties are its parameters.

## Send a reusable DTO as the body

For example, suppose an OpenAPI contract declares a reusable `User` object with string fields `name` and `email`. `POST /v1/users` references it as its JSON body:

```yaml
requestBody:
  required: true
  content:
    application/json:
      schema:
        $ref: '#/components/schemas/User'
```

Suppose that operation also declares optional query parameter `notify` (boolean), optional header `X-Request-Id` (string), and a `User` response. With root namespace `ExampleSDK`, the call is:

```php
use ExampleSDK\DTOs\User;
use ExampleSDK\V1\Users;

$body = new User();
$body->name = 'Ana';
$body->email = 'ana@example.com';

// Both calls send the User DTO as the JSON request body.
$user = Users::post($body);
$user = Users::post(body: $body);
```

The import is `ExampleSDK\DTOs\User`. There is no `DTOs\V1\Users\Post` body class for this `$ref`. A body class at that route would describe an inline body instead. The returned `$user` is also a `DTOs\User` because this example references the same schema for the response.

The DTO is the body argument. Query and headers are independent arguments; adding them does not wrap or duplicate the body DTO:

```php
use ExampleSDK\Params\Query\V1\Users\Post as UsersQuery;
use ExampleSDK\Headers\V1\Users\Post as UsersHeaders;

$user = Users::post(
    $body,
    query: new UsersQuery(notify: true),
    headers: new UsersHeaders(XRequestId: 'alta-001'),
);
```

```http
POST /v1/users?notify=true
Content-Type: application/json
X-Request-Id: alta-001

{"name":"Ana","email":"ana@example.com"}
```

These names and fields illustrate the contract described above; each generated SDK follows its own contract. Parameter aliases preserve the original letter case while removing hyphens: the declared header `X-Request-Id` becomes PHP field `XRequestId`, whereas `on-behalf-of` becomes `onBehalfOf`. Serialization restores the original wire name. Normal client configuration and authentication still apply (see [the ready-to-use client](READY_TO_USE_CLIENT.md)). Validation belongs to model construction and property assignment hooks; sending serializes current values without validating those models again. JSON DTOs retain their hydration constructor; assign their properties as shown rather than using the named-field constructors of parameter objects. Call `validate()` explicitly when you need a whole-model check, including the documented native-array mutation cases.

## When query and headers can be omitted

`query` and `headers` are optional at the call site when every parameter declared in their group is optional. For the example above, all these calls are valid:

```php
Users::post($body);
Users::post($body, query: new UsersQuery(notify: true));
Users::post($body, headers: new UsersHeaders(XRequestId: 'alta-001'));
Users::post(
    $body,
    query: new UsersQuery(notify: true),
    headers: new UsersHeaders(XRequestId: 'alta-001'),
);
```

| What the contract declares | What the caller must provide |
| --- | --- |
| No parameters in a location | No group or argument is generated for that location. |
| Only optional query parameters | Omit `query`, or provide its generated query object. |
| Only optional header parameters | Omit `headers`, or provide its generated header object. |
| A required query or header parameter | Provide its group and fill all required fields. Omitting the group is rejected before the HTTP request is sent. |
| A required request body | Provide `body`, independently of whether query or headers are optional. |
| An optional form with a closed, empty schema | Call the operation without `body`. The SDK sends no request body. |

Generated query and header arguments have nullable types and default to `null` so the position of other arguments remains stable. That signature does not make required contract fields optional: the generated operation checks required groups, and the parameter objects validate required fields. Passing `null` does not bypass those requirements. The same rules apply to cookies. Header groups here describe operation parameters; authentication and configured client headers are handled separately.

Method arguments appear in this order: route identifier or existing `PathParams`, body, query, headers, cookies, including only arguments relevant to the operation. For example, an update with a route identifier and JSON body is `Users::patchById($id, $body)`; a query-only list can be `Users::get(query: $query)`. Named arguments let you supply headers while omitting optional query parameters.

If a previous SDK exposed an optional empty form, remove `body:` or the positional argument used for that form, including `Omitted::Value` when it was passed as a placeholder. Pass the query and headers by name. See [empty objects](EMPTY_OBJECTS.md).

## Query and form examples

For operations with the corresponding contract declarations:

```php
Customers::get(
    query: new Params\Query\V1\Customers\Get(email: 'a@b.com', limit: 20),
);

Customers::post(
    body: new Bodies\Form\V1\Customers\Post(email: 'a@b.com', name: 'Ana'),
);

Senders::post(
    body: $body,
    headers: new Headers\V3\Senders\Post(onBehalfOf: 'subuser1'),
);
```

Parameter constructors expose typed named arguments and check required fields and assignment rules. Query parameters go in the URL, form fields in the request body, and header fields in HTTP headers. Query parameter objects and inline form bodies can also be cast to a string using their generated serialization metadata. `Headers::toArray()` preserves OpenAPI names such as `on-behalf-of`. Objects nested inside form bodies remain DTOs, and the operation's existing form encoding metadata determines their representation. Query, header, form and multipart encoding continues to use the runtime serializers.

## Omission and explicit null

Optional input fields remain uninitialized until supplied. Constructor defaults use `Omitted::Value`, so explicitly assigning null remains distinguishable from omission in the model. Query, header and form serializers retain their existing wire rules, including omission of null parameter values. An optional JSON body also defaults to `Omitted::Value`. Omitting it sends no body, while explicitly passing null sends JSON `null` when the contract permits it, including through the static facades.

## Union lookup and runtime dependency

An optional `AnyOf::MAP` indexes object tags when every object variant declares disjoint string values for the same property. The selector still checks the selected branch. Missing or unknown tags and overlapping variants use the ordinary union selector. `--union-schemas` keeps full-schema matching.

The runtime candidate must be released before publishing SDKs generated by this version. The generator CI includes a paired-runtime job that installs the runtime from `main`, aliased as 2.1.0 until that release is published. This keeps the check valid after feature branches are merged and removed. Replace that candidate dependency with the published runtime when preparing the coordinated release.


## Who serializes each input

The HTTP call uses the input object's own serializer. `QueryParams::__toString()` produces the query string; security query overrides use its `toQueryString()` method so existing encoding and credential precedence are preserved. `Headers::toArray()` produces the string-valued PSR-7 map; its `__toString()` is a textual header block. `CookieParams::__toString()` produces the Cookie value. `FormBody::__toString()` produces the form body. DTOs own request JSON output through `toJsonForRequest()`; request-direction serialization omits read-only properties.

The generator stores query/header/cookie encoding metadata on those input classes. Inline form classes own their form formats. Referenced schema DTOs remain shared: the existing codecs apply operation-specific form/multipart encoding to their Model fields. No extra DTO is generated for another media type. `ApiClient` delegates input, URL and request preparation to the existing builders. Sending or serializing does not invoke model validation. Model construction and property hooks provide the automatic checks.

## Migrating from combined inputs

Generator 3.x could still emit one combined object per operation with `--legacy-inputs`. Since 4.0.0 only the separate classes are generated, and `GetParams`, `PostParams`, `Requests`, `Api/Operations` and `OperationCatalog` are gone. Calls change like this (accounts example):

```php
// 3.x with --legacy-inputs
$params = new GetParams\Users\ById();
$params->verbose = true;
$user = $users->getById(7, $params);

$create = new PostParams\Users((object) ['notify' => true, 'X-Request-Id' => 'r1', 'body' => (object) ['name' => 'Ana']]);
$users->post($create);

// 4.0.0
$user = $users->getById(7, new Params\Query\Users\ById\Get(verbose: true));

$users->post(
    new DTOs\NewUser((object) ['name' => 'Ana']),
    new Params\Query\Users\Post(notify: true),
    new Headers\Users\Post(XRequestId: 'r1'),
);
```

The generated method passes each argument to the runtime by its location:

```php
public function getById(int $id, ?\Example\AccountsSdk\Params\Query\Users\ById\Get $query = null): \Example\AccountsSdk\DTOs\User
{
    /** @var \Example\AccountsSdk\DTOs\User $result */
    $result = $this->executeInputs(self::operation(self::GET_BY_ID), path: ['id' => $id], query: $query);
    return $result;
}
```

Operation metadata no longer has `errors`: an error status is described once in `errorResponses`, and its DTO is `ApiException::$error`.
