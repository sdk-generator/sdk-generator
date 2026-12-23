# DTOs, lists and maps

The contract determines the PHP representation. A record with named fields becomes a DTO. A list has an element type. A dictionary has arbitrary keys and a value type. Open objects that have no declared fields may use `stdClass`.

In the Accounts fixture, the `labels` field is a list of strings. The compiler shares equivalent inline scalar collections within the SDK.

```php
use Example\Accounts\Collections\Strings;
use Example\Accounts\DTOs\User;

$user = User::hydrate((object) ['id' => 7, 'name' => 'Ana', 'labels' => ['one']]);
$user->labels[] = 'two';
$user->labels = new Strings(['first', 'second']);
$payload = $user->payload();
```

`TypedCollection` emits a JSON list even with gaps in its indices. `TypedMap` preserves keys and emits a JSON object, including for an empty map. Both inherit the native item type from the generated collection's protected `$type` property. PHP checks the value when you write it. The [Typed Array guide](https://github.com/sdk-generator/typed-array/tree/v2.0.0) describes the difference from a plain `TypedArray`.

## Objects without named fields

For a JSON body declared as `{"type":"object","minProperties":1}`, pass the object itself. The generated method accepts `stdClass` and rejects an empty object before calling the transport.

```php
namespace App;

use \InfobipSDK\Api\Ccaas1ConversationsMetadataApi;
use \stdClass;

$metadata = new stdClass();
$metadata->channel = 'support';
Ccaas1ConversationsMetadataApi::patchByConversationId('123', $metadata);
```

The body is `{"channel":"support"}`. A key with a null value counts as a property. For an optional body, omitting it is different from sending `{}`.

For nested objects the parent DTO checks the limits on the outgoing data. A field declared as an object with no named properties and `additionalProperties: false` only accepts `{}`. The compiler omits optional URL-encoded forms that allow no fields. A dictionary with typed values still uses a typed map.

## Enum names

A named enum keeps the name of its schema. For an anonymous enum, the parent supplies the namespace and its class name prefixes the field. For example, the `usage` field in `DTOs\V1\SetupIntents\Post` uses `Enums\V1\SetupIntents\PostUsage`. The same field in `DTOs\V1\Sources\Post` has a different type.

```php
use \StripeSDK\Enums\V1\SetupIntents\PostUsage as SetupUsage;
use \StripeSDK\Enums\V1\Sources\PostUsage as SourceUsage;

$setup->usage = SetupUsage::OffSession;
$source->usage = SourceUsage::Reusable;
```

Removing the setup intent operation leaves the source import unchanged. The [regression tests](../tests/StableNamesTest.php) also cover lists and repeated references to a single enum.

Inline parameter enums follow the route, HTTP verb and parameter group. For example, `GET /annotations` in eLife uses `Enums\Annotations\Get\QueryUseDate`. Even if two operations accept the same values today, their anonymous types can evolve independently. Reuse an explicit schema reference to share a type between owners.

When upgrading, check each property's declared type before updating its import. The same short name can occur in several namespaces. The PHP type changes leave the values sent to the API intact.

## Names and validation

Ordinary component keys determine [DTO namespaces](COMPILER.md#dto-namespaces). When a key starts with 64 hexadecimal digits and a dot, the generator uses the schema title or, if absent, the part after the dot. The full key still resolves each `$ref`. For example, four qualified Infobip response schemas produce one `StatusCodeResponse` class.

Matching titles alone are insufficient. Reuse requires matching declarations, including required fields and constraints. Direct enum references must agree on both the component name and declaration. Distinct union branches retain their own types.

The generator imports external classes with `use`, groups names from the same namespace and aliases conflicting names. Wire keys and other literals keep their original spelling.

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

## Fixed fields and unions

**Unreleased.** The compiler can turn a required, non-nullable field with one allowed value in both directions into a public constant. Optional, nullable, request-only and response-only fields remain properties. Backed enums still represent choices.

For example, the following excerpts use short class names for readability.

```php
use SDKRuntime\Attributes\{Discriminator, Wire};
use SDKRuntime\Models\DTO;

final class Card extends DTO
{
    #[Wire('object')]
    public const string OBJECT = 'card';
}

final class ApiErrors extends DTO
{
    #[Discriminator('object')]
    public BankAccount|Card|Source $source;
}
```

After regeneration, read `Card::OBJECT` directly and remove assignments to `$card->object`. The runtime includes `"object":"card"` in the payload. On input, each member of the union declares its own tag. The compiler keeps explicit mappings for aliases, nested decisions and missing-tag fallbacks. For example, `Customer` and `DeletedCustomer` share the same `object` value, so the selector uses `deleted` instead.

Compare JSON objects by key and lists by index when reviewing regenerated SDKs. The order of object fields can change. Review [the model tests](../tests/GeneratedModelsTest.php) and [the limits of union handling](SUPPORTED_SCOPE.md) before relying on an ambiguous schema.
