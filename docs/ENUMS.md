# Enums and clearing a field

## Where enums live

Every enum of an SDK is a backed enum in `Enums`, named `<Name>Enum`. There is one enum for each backing type (`string` or
`int`) and set of values, however many schemas, properties and parameters use it.

| The API declares | The SDK has |
| --- | --- |
| A named schema `Role` with `enum: [admin, viewer]` | `Enums\RoleEnum` |
| Properties `NewUser.role` and `User.role` with the same values | the same `Enums\RoleEnum` |
| A query parameter `sort` with `enum: [asc, desc]` | `Enums\SortEnum` |
| `credit_note.status` and `refund.status` with different values | `Enums\Status\CreditNoteEnum` and `Enums\Status\RefundEnum` |

An enum takes the name of its named schema, or else of the first property or parameter that declares it, or else of the first
list of it. A name that no other enum takes stays at the root of `Enums`. When different enums would get the same name, none
keeps it: they go in a folder of that name, and each is named after what owns it (the schema, or the route of a parameter;
the method and place of a parameter, `Get` or `Query`, are not owners). Only the last words of the owner's name that no other
owner in the folder ends with are kept, at least two of them, or all when the name is shorter. Owners with the same name take
a number (`Status\ItemsEnum`, `Status\Items2Enum`). The names are decided once the whole API has been read, so the same
document always gives the same names.

In Stripe, 543 of the 727 enums share a name with another (59 are called `status` and 133 `type`):

| Stripe schema and field | Enum |
| --- | --- |
| `credit_note.status` | `Enums\Status\CreditNoteEnum` |
| `payment_flows_private_payment_methods_card_details_api_resource_enterprise_features_incremental_authorization_incremental_authorization.status` | `Enums\Status\IncrementalAuthorizationEnum` |
| `balance_transaction.type` | `Enums\Type\BalanceTransactionEnum` |
| `tax_product_registrations_resource_country_options_eu_standard.place_of_supply_scheme` | `Enums\PlaceOfSupplyScheme\EuStandardEnum` |
| `customer.tax_exempt` (`exempt`, `none`, `reverse`) | `Enums\TaxExempt\CustomerEnum` |
| `tax_exempt` of `POST /v1/customers` (also `""`) | `Enums\TaxExempt\V1CustomersEnum` |

The longest Stripe enum is `Enums\RegistrationType\SettingsPaymentMethodOptionsBillieCompanyDetailsEnum` (73 characters):
its owners end in the same five words and differ only before them.

The enum's PHPDoc says what it is and where the API uses it:

```php
namespace StripeSDK\Enums\Status;

/**
 * Indicates whether or not the incremental authorization feature is supported.
 *
 * Used by:
 * - payment_flows_private_payment_methods_card_details_api_resource_multicapture.Status
 * - ...
 */
enum IncrementalAuthorizationEnum: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
}
```

A list of an enum is next to it under `Collections`: `Collections\RoleEnumArray`, `Collections\Status\CreditNoteEnumArray` (see
[collections](COLLECTIONS.md)). An enum list or enum property never repeats the values as a rule: the enum already refuses
any other value.

### Using them

```php
use StripeSDK\Enums\TaxExempt\V1CustomersEnum;

$body->tax_exempt = V1CustomersEnum::Exempt;        // sent as "exempt"
if ($body->tax_exempt === V1CustomersEnum::Empty_) {
    // "" is sent, which Stripe takes as clearing it
}
```

Among other values, `""` is one more case (`Empty_`, since `empty` is a PHP keyword).

## Clearing a field

Some APIs take an empty string to clear a field, and say so with a union of the value and `""`:

```json
"business_name": {"anyOf": [{"type": "string", "maxLength": 150}, {"type": "string", "enum": [""]}]}
```

For `anyOf`, a branch limited to `""` (`{"type": "string", "enum": [""]}` or `{"const": ""}` with no other rule) represents an instruction to clear the field. The property accepts the other branches' type or `\SDKGenerator\Runtime\Clear`.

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

A `oneOf` keeps its generated union wrapper and checks that exactly one branch matches. For example, `{"oneOf": [{"type": "string"}, {"const": ""}]}` accepts a nonempty string and rejects `""` because it matches both branches. Use the generated wrapper's `fromValue()` for a `oneOf` input.

## Migrating

Regenerate the SDK, then:

1. Replace enum class names: `Enums\V1\Customers\Post\TaxExemptEnum` is now `Enums\TaxExempt\V1CustomersEnum`, and an enum whose name
   others share is in the folder of that name (`Enums\Status\CreditNoteEnum`). The PHPDoc of each lists the schemas and
   parameters that use it.
2. Two enums with the same values are one class now: code that used both keeps working once both names point to the one.
3. Where a property was a union class of a value and `""` (`BusinessNameDTO`, an `AnyOf` with a `NameDTOVariant2Enum` branch),
   assign the value directly, or `Clear::Value` to empty the field. `fromValue()` and `matchedVariants()` are not needed.

In Stripe this removes 4,979 files (12,784 to 7,805): 4,375 enum files become 727, and 1,156 properties become `X|Clear`.
