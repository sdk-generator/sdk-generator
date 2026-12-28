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

## Extra response fields

Generated records with named fields extend `DTO`. SDK Runtime 5 lets you read a new JSON field directly, including on an item inside a collection.

```php
use Example\Accounts\DTOs\User;

$user = User::hydrate((object) ['id' => 7, 'name' => 'Ana', 'tier' => 'gold']);
$tier = $user->tier; // 'gold'
$user->name = 'Anna';
$body = $user->payload(); // Includes tier.

unset($user->tier);
$update = $user->payload(); // Omits tier.
```

A record with named fields keeps extra JSON keys as public properties even when the contract restricts additional values. An extra key cannot overwrite a property bound to a different wire name. Only declared fields receive their declared types and validation attributes. Send only fields the destination accepts. An object declared solely as a dictionary keeps its typed map.

## Objects without named fields

For a JSON body declared as `{"type":"object","minProperties":1}`, pass the object itself. The generated method accepts `stdClass` and rejects an empty object before calling the transport.

```php
namespace App;

use \InfobipSDK\Api\Ccaas\Resource1\Conversations\ByConversationId\MetadataApi;
use \stdClass;

$metadata = new stdClass();
$metadata->channel = 'support';
MetadataApi::patchByConversationId('123', $metadata);
```

The body is `{"channel":"support"}`. A key with a null value counts as a property. For an optional body, omitting it is different from sending `{}`.

For nested objects the parent DTO checks the limits on the outgoing data. A field declared as an object with no named properties and `additionalProperties: false` only accepts `{}`. The compiler omits optional URL-encoded forms that allow no fields. A dictionary with typed values still uses a typed map.

## Enum names

A named enum keeps its schema name. An inline enum takes its name from a parent and a field. A declared owner can supply the same type to a scalar field and list items when their wire name, backing type and set of values match. A merged declaration lives at the root of `Enums`. A different field with the same values keeps a separate type. Explicit schema references retain their declared identities. A matching component named for the parent and field takes precedence over an anonymous choice. For example, Infobip uses `EmailType` for `Email::$type` and `UrlType` for `Url::$type` even though their values match.

Stripe's `usage` fields accept different values, so each uses its own `PostUsage`.

```php
use \StripeSDK\Enums\V1\SetupIntents\PostUsage as SetupUsage;
use \StripeSDK\Enums\V1\Sources\PostUsage as SourceUsage;

$setup->usage = SetupUsage::OffSession;
$source->usage = SourceUsage::Reusable;
```

Removing the setup intent operation leaves the source import unchanged. The [regression tests](../tests/StableNamesTest.php) also cover lists and repeated references to a single enum.

Stripe's `Source::$type` uses `Enums\Source\Type`. The separate `source_type` field in payouts and transfers keeps `Enums\SourceType`. Either request can be removed without changing the other import.

```php
use \StripeSDK\Enums\SourceType;

$payout->source_type = SourceType::Card;
$transfer->source_type = SourceType::Card;
```

A named parameter can supply the parent of an inline choice, including list items. An anonymous filter without a common declaration belongs to its own route. In Casafari, V2 keeps the following imports even when the provider removes `POST /api/v1/properties/search` from the document.

```php
use \CasafariSDK\Enums\Api\V2\Properties\Search\Post\{QueryOrder, QueryOrderBy};
```

This can produce separate PHP types for identical sets of values on unrelated routes. To give several operations a single public type, reference the same enum schema or named parameter in the contract.

[Parameter groups](COMPILER.md#how-names-are-assigned) belong to their URL. An inline list of a named DTO reuses its item schema. Two lists of `shop.Line` both use `Collections\Shop\LineArray`. A list with its own named schema retains that name. Other inline lists follow their owner and field. For example, `Collections\V4\Reports\Get\Query\Ordering` uses `Enums\V4\Reports\Get\QueryOrdering` in Spaceflight News.

When upgrading, check the imports on generated properties and collections. For example, replace `SpaceflightNewsSDK\Enums\QueryOrdering` with the enum from the route that owns the list. The compiler resolves each build from the current document. It does not need the previous SDK or a list of removed endpoints.

## Names and validation

A named component keeps its [schema hierarchy](COMPILER.md#dto-namespaces). For a bundled key prefixed with 64 hexadecimal digits and a dot, the generator resolves the full reference and keeps the readable hierarchy after the prefix. For a flat key it uses the title when available.

Equivalent bundled records share a class at the root of `DTOs`. In Infobip, `MessageResultAsTo`, `MessageResultAsCc` and `MessageResultAsBcc` all declare `public Status $status;`. The email log has a different status record. Import `InfobipSDK\DTOs\EmailLog\Status` for that field. If the schema hierarchy cannot distinguish two records, their resource paths supply the namespace.

For bundled enums with conflicting titles, the readable reference key takes precedence. If the keys also match, the compiler uses the declaring model, including references inside lists and `allOf`. A choice with no declaring model can use its resource path. Changing an owning schema or the resource itself can still change its public name.

Matching titles alone are insufficient. Reuse requires matching declarations, including required fields and constraints. Direct enum references must agree on both the component name and declaration. Distinct union branches retain their own types.

A field listed in `required` alongside `allOf` is mandatory on the combined record. For example, if `Result` declares an optional `status` of type `Status`, a child can require it without repeating its type.

```yaml
Delivery:
  allOf:
    - $ref: '#/components/schemas/Result'
    - type: object
      properties:
        recipient: { type: string }
  required: [status, recipient]
```

The generated `Delivery` DTO checks both fields on send. Other children of `Result` can still omit `status` unless their contracts require it.

```php
#[Required]
public Status $status;

#[Required]
public string $recipient;
```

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

The compiler can turn a required, non-nullable field with one allowed value in both directions into a public constant. Optional, nullable, request-only and response-only fields remain properties. Backed enums still represent choices.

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
