# DTOs, lists and maps

The contract determines the PHP representation. A record with named fields becomes a DTO. A list has an element type. A dictionary has arbitrary keys and a value type. Open objects that have no declared fields may use `stdClass`.

In the Accounts fixture, the `labels` field is a list of strings. The compiler shares equivalent inline scalar collections within the SDK.

```php
use Example\Accounts\Collections\Strings;
use Example\Accounts\DTO\User;

$user = User::hydrate((object) ['id' => 7, 'name' => 'Ana', 'labels' => ['one']]);
$user->labels[] = 'two';
$user->labels = new Strings(['first', 'second']);
$payload = $user->payload();
```

`TypedCollection` emits a JSON list even with gaps in its indices. `TypedMap` preserves keys and emits a JSON object, including for an empty map. Both inherit the native item type from the generated collection's protected `$type` property. PHP checks the value when you write it. The [Typed Array guide](https://github.com/sdk-generator/typed-array/tree/v2.0.0) describes the difference from a plain `TypedArray`.

## Names and validation

A valid PHP name such as `postal_code` can stay unchanged. A field such as `display-name` needs a wire alias. The runtime applies it during hydration and outgoing conversion. When two names compete for the same property, a literal PHP identifier takes priority.

```php
use SDKRuntime\Attributes\{Length, Required, Wire};
use SDKRuntime\Models\DTO;

final class Contact extends DTO
{
    #[Wire('display-name'), Required, Length(min: 2)]
    public string $displayName;
}
```

Use native assignments for edits. An invalid PHP type fails at assignment. Required fields and supported constraints are checked on the current object graph when preparing the outgoing request. An explicit `payload()` call also runs the outgoing checks. Response hydration constructs typed objects without applying outgoing business rules.

Backed enums carry their wire values. Discriminated alternatives can select a concrete DTO, including in a list or map. The compiler can also infer tags from distinct fixed values. Review [the model tests](../tests/GeneratedModelsTest.php) and [the limits of union handling](SUPPORTED_SCOPE.md) before relying on an ambiguous schema.
