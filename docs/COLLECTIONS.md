# Collections

A list in the contract (`"type": "array"`) is a typed list in PHP, built on the [typed-array](https://github.com/sdk-generator/typed-array) library. The SDK extends the library directly: there is no runtime layer in between.

- Lists of unrestricted scalars can use `\TypedArray\StringArray`, `IntegerArray`, `FloatArray` or `BooleanArray` directly. A list of native arrays can use `\TypedArray\ArrayArray`.
- A list of a generated class (a DTO, an enum, a response) lives in the same path as its item under `Collections`. Lists with the same item type and rules share a class. A generated nullable-item collection keeps null values, including those declared by a reusable schema.
- A list of a scalar with rules is named after its type and rules (`StringMaxLength5000Array`), at the root of `Collections`, with those rules as its `$item_rules`. When a rule cannot be part of a name (a `pattern`), it is named after the property that first declares it (`ZipCodesArray`).

## Where each list lives

| Item | List |
| --- | --- |
| `string`, `int`, `float`, `bool` with no rules | `\TypedArray\StringArray`, `IntegerArray`, `FloatArray`, `BooleanArray` |
| `DTOs\Refund` | `Collections\RefundArray` |
| `DTOs\Api\AlertDocumentsV1\LocationsStructureDTO` | `Collections\Api\AlertDocumentsV1\LocationsStructureArray` |
| `Enums\StatusesEnum`, `Enums\Status\CreditNoteEnum` | `Collections\StatusesEnumArray`, `Collections\Status\CreditNoteEnumArray` |
| `Responses\Users\ById\Get\UsersByIdResponse` | `Collections\Responses\Users\ById\Get\UsersByIdResponseArray` |
| `Collections\CustomerArray` (a list of lists) | `Collections\CustomerArrayArray` |
| `string` with `maxLength: 5000` | `Collections\StringMaxLength5000Array` |
| `integer` with `minimum: -250` and `maximum: 250` | `Collections\IntegerMaximum250MinimumMinus250Array` |
| `string` with `pattern`, first declared by a property `zip_codes` | `Collections\ZipCodesArray` |

The `DTOs`, `Enums` and `Collections` folders are left out of the path, and a `DTO` suffix is dropped from the name. Since the path is the item's own, two lists cannot get the same name: Stripe has 15 different classes named `DiscountsDTOVariant1DTO`, and each one gets its own list next to it. The rare exceptions are two item names that only differ by that `DTO` suffix, or two properties of the same name whose items have different rules: the second one keeps the generator's path for derived types.

In Stripe, the refunds of a charge are a list of the `refund` schema. Before, the list was named after the property that first used it:

```php
// src/Collections/Charge/Refunds/DataCollection.php
/** @extends \SDKGenerator\Runtime\TypedArray<\StripeSDK\DTOs\Refund> */
final class DataCollection extends \SDKGenerator\Runtime\TypedArray
{
    protected string $expected_type = \StripeSDK\DTOs\Refund::class;
}

// src/DTOs/Charge/RefundsDTO.php
public \StripeSDK\Collections\Charge\Refunds\DataCollection $data;
```

Now it is named after what it holds:

```php
// src/Collections/RefundArray.php
/** @extends \TypedArray\TypedArray<\StripeSDK\DTOs\Refund> */
final class RefundArray extends \TypedArray\TypedArray
{
    protected string $expected_type = \StripeSDK\DTOs\Refund::class;
}

// src/DTOs/Charge/RefundsDTO.php
public \StripeSDK\Collections\RefundArray $data;
```

Stripe's `expand` parameters, where each item is a string of at most 5000 characters, were a list named after the first property that declared it, `Collections\Account\CapabilityFutureRequirements\CurrentlyDueCollection`. Now every one of them is a `StringMaxLength5000Array`:

```php
// src/Collections/StringMaxLength5000Array.php
/** @extends \TypedArray\TypedArray<string> */
final class StringMaxLength5000Array extends \TypedArray\TypedArray
{
    protected string $expected_type = 'string';
    protected array $item_rules = [
        'maxLength' => 5000,
    ];
}

// src/Bodies/Form/V1/AccountLinks/Post.php
public \StripeSDK\Collections\StringMaxLength5000Array $expand;
```

## Using a list

A list is an `ArrayObject` that only takes items of its type. You read it like an array and build it from one:

```php
use StripeSDK\Collections\StringMaxLength5000Array;

foreach ($charge->refunds->data as $refund) {   // each $refund is a \StripeSDK\DTOs\Refund
    echo $refund->amount;
}

$body->expand = new StringMaxLength5000Array(['account']);
$body->expand[] = 'account.settings';
count($body->expand);                            // 2
json_encode($body->expand);                      // ["account","account.settings"]
```

Every write is checked on the spot:

```php
$body->expand[] = 42;
// TypeError: the list takes strings

$body->expand[] = str_repeat('a', 5001);
// TypedArray\RuleViolation: Incorrect array item. Must satisfy maxLength 5000: a string of 5001 characters given.
```

`RuleViolation` is a `ValueError`. A list read from an answer is built with the library's `trusted()`: its items were just built with their exact type, so they are not checked twice, and an answer is read as the API sent it.

## JSON maps

A schema with typed additional properties models a JSON object whose keys can vary, such as Stripe customer metadata. A generated DTO gives that field its own map class. When the DTO reads a JSON object for that field, it constructs the map directly. The map still applies its declared value types, and its normal validation rules apply when building a request or changing an entry.

## Where each rule is checked

A single list class can be reused by several operations. For example, an operation can accept any integer while another accepts only the integer `7`. Both signatures can use `IntegerArray`.

```php
use TypedArray\IntegerArray;

$values = new IntegerArray([8]); // Valid integers.
$client->sendNumbers($values);   // Accepts any integer.
$client->sendSevens($values);    // Fails before HTTP at body[0].
```

| Rule | Where it runs |
| --- | --- |
| Item type and supported item rules such as `minLength`, `pattern` and `minimum` | On writes to the typed list. Generated collections declare their item rules in `$item_rules`. |
| Other item rules such as `const` and supported formats | On the owning field, map entry or additional property. For a list passed directly as the body, the operation checks the items before dispatch. |
| `minItems`, `maxItems` and `uniqueItems` | On the owning field or operation. A generated root response list can declare its own limits in `$array_rules`. |

For a list of integers with `format: int32`, the SDK checks the 32-bit range. Generate with `--validate-formats` to enforce formats such as `email`. The item schema determines whether a list can contain `null`. The body schema determines whether the entire body can be `null`.

Changing `$order->lines[0]` writes to the collection without reassigning the property. Call `$order->validateForRequest()` after such edits to check field and object rules, including uniqueness on the values that the request will send. Two DTOs that differ only by a `readOnly` identifier can produce identical request items.

For a root response list, call `$list->validateContents()` to check the rules declared by that collection after hydration.

## Updating code written for an earlier SDK

1. A `...Collection` class is now a `...Array` class in the path of its item. The type of each property in the generated DTO says which one.
2. `StringCollection`, `IntegerCollection`, `FloatCollection` and `BooleanCollection` are now `\TypedArray\StringArray`, `IntegerArray`, `FloatArray` and `BooleanArray`.
3. `instanceof \SDKGenerator\Runtime\TypedArray` becomes `instanceof \TypedArray\TypedArray`.
4. `(string) $list` no longer gives its JSON: use `json_encode($list)`.
5. A broken item rule is a `\TypedArray\RuleViolation` when the item is written, not an `UnexpectedValueException` later.

The generated `composer.json` requires `sdk-generator/typed-array` itself, since the SDK's classes extend it.
