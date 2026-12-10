# Enums and clearing a field

## Where enums live

Every enum of an SDK is a backed enum at the root of `Enums`, named `<Name>Enum`. There is one enum for each backing type
(`string` or `int`) and set of values, however many schemas, properties and parameters use it.

| The API declares | The SDK has |
| --- | --- |
| A named schema `Role` with `enum: [admin, viewer]` | `Enums\RoleEnum` |
| Properties `NewUser.role` and `User.role` with the same values | the same `Enums\RoleEnum` |
| A query parameter `sort` with `enum: [asc, desc]` | `Enums\SortEnum` |
| `Order.status` and `Refund.status` with different values | `Enums\OrderStatusEnum` and `Enums\RefundStatusEnum` |

An enum takes the name of its named schema, or else of the first property or parameter that declares it. When two different
enums would get the same name, none of them keeps the short one: each takes the name of what owns it before (the schema, or the
route of a parameter), one segment at a time until all are different. The method and place of a parameter (`Get`, `Query`) are
not owners. If nothing tells them apart, the later ones take a number (`StatusEnum`, `Status2Enum`). The names are decided once
the whole API has been read, so the same document always gives the same names.

The enum's PHPDoc says what it is and where the API uses it:

```php
namespace StripeSDK\Enums;

/**
 * Indicates whether or not the incremental authorization feature is supported.
 *
 * Used by:
 * - payment_flows_private_payment_methods_card_details_api_resource_multicapture.Status
 * - ...
 */
enum ...StatusEnum: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
}
```

A list of an enum is `Collections\<Name>EnumArray` (see [collections](COLLECTIONS.md)). An enum list or enum property never
repeats the values as a rule: the enum already refuses any other value.

### Using them

```php
use StripeSDK\Enums\CustomersTaxExemptEnum;

$body->tax_exempt = CustomersTaxExemptEnum::Exempt;   // sent as "exempt"
if ($customer->tax_exempt === CustomersTaxExemptEnum::Empty_) {
    // the API answered ""
}
```

Among other values, `""` is one more case (`Empty_`, since `empty` is a PHP keyword).

## Clearing a field

Some APIs take an empty string to clear a field, and say so with a union of the value and `""`:

```json
"business_name": {"anyOf": [{"type": "string", "maxLength": 150}, {"type": "string", "enum": [""]}]}
```

A branch whose only value is `""` (`{"type": "string", "enum": [""]}` or `{"const": ""}`, with no other rule) is not a value of
the field: it is an order to empty it. The property is the type of the other branches or `\SDKGenerator\Runtime\Clear`, and no
union class is generated for it:

```php
public string|\SDKGenerator\Runtime\Clear $business_name;              // maxLength 150 still applies to strings
public CustomersAddressDTO|\SDKGenerator\Runtime\Clear $address;
public CustomersMetadataMap|\SDKGenerator\Runtime\Clear $metadata;
```

```php
use SDKGenerator\Runtime\Clear;

$body->business_name = 'ACME Ltd';
$body->address = Clear::Value;     // sent as address= in a form, "" in JSON: the API removes it
```

`Clear::Value` is sent as `""`, an answer of `""` is read as `Clear::Value`, and the field's own rules are never checked
against it. When more than one other branch remains, they stay a union (`LimitDTO|Clear`). A `""` branch with a rule of its own
(`maxLength: 0`), `""` among other enum values, and a schema that is only `enum: [""]` are generated as before.

The rule looks only at the shape of the schema, never at which API it is.

## Migrating

Regenerate the SDK, then:

1. Replace enum class names: `Enums\V1\Customers\Post\TaxExemptEnum` is now `Enums\CustomersTaxExemptEnum`. Every enum is
   directly under `Enums`; the PHPDoc of each lists the schemas and parameters that use it.
2. Two enums with the same values are one class now: code that used both keeps working once both names point to the one.
3. Where a property was a union class of a value and `""` (`BusinessNameDTO`, an `AnyOf` with a `NameDTOVariant2Enum` branch),
   assign the value directly, or `Clear::Value` to empty the field. `fromValue()` and `matchedVariants()` are not needed.

In Stripe this removes 4,979 files (12,784 to 7,805): 4,375 enum files become 727, and 1,156 properties become `X|Clear`.
