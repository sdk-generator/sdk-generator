# Separate operation inputs

Generate this API with `--separate-inputs`, or pass `separateInputs: true` to `PhpExecutableEmitter`. This mode requires runtime `^2.1.0`. It changes generated call signatures, so regenerate and migrate each SDK explicitly.

```sh
php bin/generate-sdk.php --separate-inputs contract.json output StripeSDK example/stripe-sdk
```

Fields and validation are shared by `Model`. JSON DTOs add hydration and JSON interfaces. Query, header and cookie objects extend `Param` through `QueryParams`, `Headers` and `CookieParams`. Inline form bodies extend `FormBody`. Existing collections retain their native collection inheritance and validation.

Input classes follow the route and include the operation verb, so GET and POST on the same route can declare different query parameters or headers.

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

Method arguments appear in this order: route identifier or existing `PathParams`, body, query, headers, cookies. Required query/header/cookie groups are checked before sending a request. Parameter constructors expose typed named arguments and check required fields and assignment rules. `Headers::toArray()` preserves OpenAPI names such as `on-behalf-of`.

Optional input fields remain uninitialized until supplied. Constructor defaults use `Omitted::Value`, so explicitly assigning null remains distinguishable from omission in the model. Query, header and form serializers retain their existing wire rules, including omission of null parameter values. An optional JSON body also defaults to `Omitted::Value`. Omitting it sends no body, while explicitly passing null sends JSON `null` when the contract permits it, including through the static facades.

Inline JSON bodies live under `DTOs/<route>/<Verb>.php`. Inline URL-encoded bodies live under `Bodies/Form/<route>/<Verb>.php`. Reusable referenced schemas retain their DTO identity. Objects nested inside form bodies remain DTOs, and the operation’s existing form encoding metadata determines their representation. Query, header, form and multipart encoding continues to use the runtime serializers. Query parameter objects and inline form bodies can also be cast to a string using their generated serialization metadata. Headers expose their wire names and values through `toArray()`.

An optional `AnyOf::MAP` indexes object tags when every object variant declares disjoint string values for the same property. The selector still checks the selected branch. Missing or unknown tags and overlapping variants use the ordinary union selector. `--union-schemas` keeps full-schema matching.

The runtime candidate must be released before publishing SDKs generated in this mode. The generator CI includes a paired-runtime job that installs the runtime from `main`, aliased as 2.1.0 until that release is published. This keeps the check valid after feature branches are merged and removed. Replace that candidate dependency with the published runtime when preparing the coordinated release.
