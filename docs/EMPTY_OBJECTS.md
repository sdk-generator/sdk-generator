# Empty objects

When a contract declares an object with nothing to type (no properties, no typed additional properties, no validation rules, no discriminator and no alternatives), the generator does not create a class for it. The SDK uses PHP's `\stdClass` instead, because a class with no fields would add a file, an autoload and validation work without checking anything.

This applies to named schemas, inline objects, collection items, response bodies and form bodies. With `additionalProperties: false`, typed model fields and request bodies reject extra keys. Maps with typed values retain their own generated type. Responses use the runtime's tolerant hydration policy, so a `stdClass` response preserves fields received on the wire. Owning DTOs can check closed empty fields with `validateForResponse()`.

## What changes in a generated SDK

### Properties

Stripe declares `destination_details_unimplemented` as an object with no properties, and uses it for every refund destination that carries no details (`affirm`, `alipay` and others):

```json
"destination_details_unimplemented": { "type": "object", "properties": {} }
```

Before, the generator emitted an empty DTO and typed the properties with it:

```php
// src/DTOs/DestinationDetailsUnimplemented.php
final class DestinationDetailsUnimplemented extends \SDKGenerator\Runtime\DTO
{
}

// src/DTOs/RefundDestinationDetails.php
public \StripeSDK\DTOs\DestinationDetailsUnimplemented $affirm;
public \StripeSDK\DTOs\DestinationDetailsUnimplemented $alipay;
```

Now there is no class, and the properties are plain objects:

```php
// src/DTOs/RefundDestinationDetails.php
public \stdClass $affirm;
public \stdClass $alipay;
```

Reading a response works as before. JSON `{}` arrives as an empty `\stdClass`, and any member the API adds later stays readable:

```php
$refund = Refunds::getByRefund('re_123');
$affirm = $refund->destination_details->affirm; // \stdClass
```

To send one, assign an object, not an array, so that it is encoded as `{}` and not as `[]`:

```php
$details->affirm = new \stdClass();
```

### Optional empty form bodies

Many Stripe `GET` and `DELETE` operations declare an optional form body with no fields. Before, the generator emitted an empty form class and a `body` argument that only accepted `Omitted::Value`:

```php
public function get(
    \StripeSDK\Bodies\Form\V1\Customers\Get|\SDKGenerator\Runtime\Omitted $body = \SDKGenerator\Runtime\Omitted::Value,
    ?\StripeSDK\Params\Query\V1\Customers\Get $query = null,
): ...
```

Now the argument is gone and nothing is sent:

```php
public function get(?\StripeSDK\Params\Query\V1\Customers\Get $query = null): ...

Customers::get(query: new Get(limit: 10));
Customers::deleteByCustomer('cus_123');
```

A required empty form body keeps its `body` argument typed as `\stdClass`. Send `new \stdClass()` for a closed empty form with no fields. An optional empty form with no explicit `additionalProperties: false` retains the argument.

### Unions

A branch of `anyOf` or `oneOf` that is an empty object is listed as `\stdClass::class` in the union's `TYPES`.

## Migrating calls

- Remove `body:` (or the positional `Omitted::Value` placeholder) from calls to operations whose optional form body was empty. Pass query, headers and cookies by name.
- Replace `new SomeEmptyDto()` with `new \stdClass()`.
- Replace type hints and `instanceof` checks on removed empty classes with `\stdClass`.

## Measured effect

Stripe regenerated from the same contract, compared with the same generator before the change:

| | Before | After |
| --- | ---: | ---: |
| PHP files in `src/` | 13,564 | 12,786 |
| Empty form body classes | 298 | 0 |
| Empty DTO classes | 480 | 0 |
