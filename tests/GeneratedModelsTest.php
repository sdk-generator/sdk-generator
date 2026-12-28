<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKClient\Serializers\FormSerializer;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Compiler\Types;
use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Contract\DiscriminatorDefinition;
use SDKGenerator\Generator\Contract\ModelDefinition;
use SDKGenerator\Generator\Contract\OperationDefinition;
use SDKGenerator\Generator\Contract\ParameterDefinition;
use SDKGenerator\Generator\Contract\PropertyDefinition;
use SDKGenerator\Generator\Contract\ParameterSerialization;
use SDKGenerator\Generator\Contract\ResponseDefinition;
use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKRuntime\Models\ValidationException;
use TypedArray\{TypedCollection, TypedMap};

final class GeneratedModelsTest extends TestCase
{
    /** @param array<string, Schema> $schemas */
    private static function contract(array $schemas): ApiContract
    {
        $models = [];
        foreach ($schemas as $name => $schema) {
            $models[] = new ModelDefinition($name, $schema);
        }
        return new ApiContract('Test', [], $models, []);
    }

    private static function ref(string $name): Schema
    {
        return new Schema(Kind::Reference, reference: $name);
    }

    public function testOpaqueQualifiersPreserveNamesReferencesAndConstraints(): void
    {
        $a = str_repeat('a', 64) . '.';
        $b = str_repeat('b', 64) . '.';
        $status = new Schema(Kind::String, enumValues: ['OK', 'ERROR'], title: 'StatusCode');
        $record = static fn (string $prefix, bool $required = false): Schema => new Schema(Kind::Object,
            properties: [new PropertyDefinition('status', self::ref($prefix . 'Code'), $required)],
            title: 'StatusCodeResponse',
        );
        $types = new Types(self::contract([
            $a . 'Payments.Other' => new Schema(Kind::String, enumValues: ['OPEN', 'CLOSED'], title: 'Status'),
            $a . 'Result' => $record($a),
            $a . 'Code' => $status,
            $b . 'Orders.Other' => new Schema(Kind::String, enumValues: ['OK', 'ERROR'], title: 'Status'),
            $b . 'Result' => $record($b),
            $b . 'Code' => clone $status,
            $b . 'Required' => $record($b, true),
            $b . 'Fallback' => new Schema(Kind::Object, properties: [new PropertyDefinition('n', new Schema(Kind::Integer), false)]),
            'Invoice' => $record($a),
        ]), 'Qualified');
        $expected = $types->type(self::ref($a . 'Result'), 'Unused');
        self::assertSame('\Qualified\DTOs\StatusCodeResponse', $expected);
        self::assertSame($expected, $types->type(self::ref($b . 'Result'), 'Unused'));
        self::assertNotSame($expected, $types->type(self::ref($b . 'Required'), 'Unused'));
        self::assertSame('\Qualified\DTOs\Invoice', $types->type(self::ref('Invoice'), 'Unused'));
        self::assertSame('\Qualified\DTOs\Fallback', $types->type(self::ref($b . 'Fallback'), 'Unused'));

        $files = iterator_to_array($types->files());
        self::assertCount(7, $files);
        self::assertNotSame(
            $types->type(self::ref($a . 'Code'), 'Unused'),
            $types->type(self::ref($b . 'Orders.Other'), 'Unused'),
        );
        FixtureClient::loadFiles('Qualified', $files);
        $dto = \Qualified\DTOs\StatusCodeResponse::hydrate((object) ['status' => 'OK']);
        self::assertSame(\Qualified\Enums\StatusCode::OK, $dto->status);
        self::assertEquals((object) ['status' => 'OK'], $dto->payload());
    }

    public function testMatchingValuesDoNotEraseNamedEnumReferences(): void
    {
        $mode = new Schema(Kind::String, enumValues: ['always', 'never']);
        $record = static fn (string $reference): Schema => new Schema(Kind::Object,
            properties: [new PropertyDefinition('mode', self::ref($reference), true)],
            title: 'Settings',
        );
        $a = str_repeat('a', 64) . '.Redirect.Settings';
        $b = str_repeat('b', 64) . '.Tax.Settings';
        $types = new Types(self::contract([
            'RedirectMode' => $mode,
            'TaxMode' => clone $mode,
            $a => $record('RedirectMode'),
            $b => $record('TaxMode'),
        ]), 'Modes');

        self::assertNotSame($types->type(self::ref($a), 'Unused'), $types->type(self::ref($b), 'Unused'));
        FixtureClient::loadFiles('Modes', iterator_to_array($types->files()));
        $data = (object) ['mode' => 'always'];
        self::assertSame(\Modes\Enums\RedirectMode::Always, \Modes\DTOs\Redirect\Settings::hydrate($data)->mode);
        self::assertSame(\Modes\Enums\TaxMode::Always, \Modes\DTOs\Tax\Settings::hydrate($data)->mode);
    }

    public function testIdenticalDiscriminatorTargetsKeepTheirOwnClasses(): void
    {
        $a = str_repeat('a', 64) . '.Added.Event';
        $b = str_repeat('b', 64) . '.Removed.Event';
        $event = new Schema(Kind::Object, properties: [new PropertyDefinition('kind', new Schema(Kind::String), true)]);
        $choice = new Schema(Kind::OneOf, branches: [self::ref($a), self::ref($b)],
            discriminator: new DiscriminatorDefinition('kind', ['added' => $a, 'removed' => $b]));
        $types = new Types(self::contract([
            $a => $event, $b => clone $event,
            'Envelope' => new Schema(Kind::Object, properties: [new PropertyDefinition('event', $choice, true)]),
        ]), 'Events');
        FixtureClient::loadFiles('Events', iterator_to_array($types->files()));
        $added = \Events\DTOs\Envelope::hydrate((object) ['event' => (object) ['kind' => 'added']]);
        $removed = \Events\DTOs\Envelope::hydrate((object) ['event' => (object) ['kind' => 'removed']]);
        self::assertNotSame($added->event::class, $removed->event::class);
        self::assertSame($types->type(self::ref($a), 'Unused'), '\\' . $added->event::class);
        self::assertSame($types->type(self::ref($b), 'Unused'), '\\' . $removed->event::class);
    }

    public function testNestedListsMapsAliasesAndEnumCollisionsRoundTrip(): void
    {
        $status = new Schema(Kind::String, enumValues: ['', '+', '-', 'a-b', 'a_b', 'class', "'"]);
        $node = new Schema(Kind::Object, properties: [
            new PropertyDefinition('status', self::ref('Status'), true),
            new PropertyDefinition('display-name', new Schema(Kind::String), false),
            new PropertyDefinition('displayName', new Schema(Kind::Integer), false),
            new PropertyDefinition('next', new Schema(Kind::AnyOf, branches: [self::ref('Node'), new Schema(Kind::Null)]), false),
            new PropertyDefinition('children', new Schema(Kind::Array, items: self::ref('Node')), false),
            new PropertyDefinition('codes', new Schema(Kind::Array, items: new Schema(Kind::Reference, nullable: true, reference: 'Status')), false),
            new PropertyDefinition('by-id', new Schema(Kind::Object, additionalProperties: self::ref('Node')), false),
        ], additionalProperties: new Schema(Kind::Integer));
        $contract = self::contract(['Node' => $node, 'Status' => $status, 'NodeAlias' => self::ref('Node')]);
        $types = new Types($contract, 'Graph');
        self::assertSame('\Graph\DTOs\Node', $types->type(self::ref('NodeAlias'), 'Other'));
        $files = iterator_to_array($types->files());
        self::assertSame($files, iterator_to_array($types->files()));
        self::assertArrayNotHasKey('src/DTOs/NodeAlias.php', $files);
        FixtureClient::loadFiles('Graph', $files);
        $json = '{"status":"a_b","display-name":"Hi","displayName":3,"children":[{"status":"class"}],'
            . '"codes":["+",null],"next":null,"by-id":{"k":{"status":"-"}},"extra":42}';
        $record = \Graph\DTOs\Node::hydrate(json_decode($json, flags: JSON_THROW_ON_ERROR));
        self::assertCount(7, \Graph\Enums\Status::cases());
        self::assertInstanceOf(TypedCollection::class, $record->children);
        self::assertInstanceOf(TypedMap::class, $record->byId);
        self::assertSame(42, $record->extra);
        self::assertSame(3, $record->displayName);
        self::assertSame('Hi', $record->displayName2);
        self::assertSame('-', $record->byId['k']->status->value);
        self::assertEquals(json_decode($json), $record->payload());
    }

    public function testListsWithTheSameNamedItemUseOneCollectionInTheSchemaNamespace(): void
    {
        $items = static fn (): Schema => new Schema(Kind::Array, items: self::ref('shop.Line'));
        $contract = self::contract([
            'Order' => new Schema(Kind::Object, properties: [
                new PropertyDefinition('lines', $items(), false),
                new PropertyDefinition('returns', $items(), false),
            ]),
            'shop.Line' => new Schema(Kind::Object, properties: [new PropertyDefinition('id', new Schema(Kind::Integer), true)]),
            'InvoiceLines' => $items(),
        ]);
        $files = iterator_to_array((new Types($contract, 'Orders'))->files());
        self::assertArrayHasKey('src/Collections/Shop/LineArray.php', $files);
        self::assertArrayHasKey('src/Collections/InvoiceLines.php', $files);
        self::assertCount(2, preg_grep('~^src/Collections/~', array_keys($files)));
        self::assertSame(2, substr_count($files['src/DTOs/Order.php'], 'public LineArray $'));
        FixtureClient::loadFiles('Orders', $files);
        $data = (object) ['lines' => [(object) ['id' => 1]], 'returns' => []];
        $order = \Orders\DTOs\Order::hydrate($data);
        self::assertInstanceOf(\Orders\DTOs\Shop\Line::class, $order->lines[0]);
        self::assertEquals($data, $order->payload());
    }

    public function testRecordsKeepUnknownFieldsDirectly(): void
    {
        $fields = [new PropertyDefinition('id', new Schema(Kind::String), true)];
        $types = new Types(self::contract([
            'Item' => new Schema(Kind::Object, properties: $fields),
            'Closed' => new Schema(Kind::Object, properties: $fields, additionalProperties: false),
            'Mapped' => new Schema(Kind::Object, properties: $fields, additionalProperties: true),
        ]), 'ExtraFields');
        FixtureClient::loadFiles('ExtraFields', iterator_to_array($types->files()));

        $input = (object) ['id' => '1', 'note' => 'response'];
        foreach ([\ExtraFields\DTOs\Item::class, \ExtraFields\DTOs\Closed::class, \ExtraFields\DTOs\Mapped::class] as $class) {
            $item = $class::hydrate($input);
            self::assertSame('response', $item->note);
            self::assertFalse(property_exists($item, 'additionalProperties'));
            self::assertEquals($input, $item->payload());
        }
    }

    public function testListsAndExclusiveIntegerBoundsUseNativeAttributes(): void
    {
        $schema = new Schema(Kind::Object, properties: [
            new PropertyDefinition('tags', new Schema(Kind::Array, items: new Schema(Kind::String),
                validation: ['maxItems' => 2, 'uniqueItems' => true]), false),
            new PropertyDefinition('qty', new Schema(Kind::Integer,
                validation: ['exclusiveMinimum' => 0, 'exclusiveMaximum' => 4, 'maximum' => 2]), true),
        ]);
        $files = iterator_to_array((new Types(self::contract(['Order' => $schema]), 'Limits'))->files());
        $source = $files['src/DTOs/Order.php'];
        self::assertStringContainsString('Length(max: 2)', $source);
        self::assertStringContainsString('Range(min: 1, max: 2)', $source);
        self::assertStringNotContainsString('Schema(', $source);
        FixtureClient::loadFiles('Limits', $files);
        $data = (object) ['tags' => ['a', 'b'], 'qty' => 1];
        self::assertEquals($data, \Limits\DTOs\Order::hydrate($data)->payload());
        foreach (['qty' => 0, 'tags' => ['a', 'b', 'c']] as $field => $invalid) {
            $item = \Limits\DTOs\Order::hydrate((object) ([$field => $invalid] + (array) $data));
            try {
                $item->payload();
                self::fail("Invalid $field accepted");
            } catch (ValidationException $e) {
                self::assertSame($field, $e->field);
            }
        }
    }

    public function testComposedPatternsAndNumericAlternativesKeepTheirFieldChecks(): void
    {
        $document = json_decode((string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi31.json'), true, flags: JSON_THROW_ON_ERROR);
        $schemas = &$document['components']['schemas'];
        $schemas['MediaType'] = ['type' => 'string', 'pattern' => '^[a-z]+/[a-z0-9]+$'];
        $coordinate = [['type' => 'number', 'minimum' => -90, 'maximum' => 90], ['type' => 'string']];
        $schemas['Clip'] = ['type' => 'object', 'required' => ['mime'], 'properties' => [
            'mime' => ['allOf' => [['$ref' => '#/components/schemas/MediaType'], ['pattern' => '^video/']]],
            'latitude' => ['type' => 'object', 'oneOf' => $coordinate],
            'value' => ['anyOf' => array_reverse($coordinate)],
        ]];
        $contract = (new SpecificationNormalizer(repair: true))->fromDocument($document);
        $files = iterator_to_array((new Types($contract, 'Composed'))->files());
        $source = $files['src/DTOs/Clip.php'];
        self::assertStringContainsString('public string $mime;', $source);
        self::assertStringContainsString('public float|string $latitude;', $source);
        FixtureClient::loadFiles('Composed', $files);
        $valid = ['mime' => 'video/mp4', 'latitude' => '{{latitude}}', 'value' => -90.0];
        self::assertEquals((object) $valid, \Composed\DTOs\Clip::hydrate((object) $valid)->payload());
        foreach ([['mime', 'audio/mp4'], ['mime', 'video/'], ['latitude', 90.1], ['value', -91]] as [$field, $bad]) {
            $dto = \Composed\DTOs\Clip::hydrate((object) ([$field => $bad] + $valid));
            try {
                $dto->payload();
                self::fail("Invalid $field accepted");
            } catch (ValidationException $e) {
                self::assertSame($field, $e->field);
            }
        }
    }

    public function testTaggedObjectsHydrateInPropertiesListsAndMaps(): void
    {
        $contract = (new Source())->read(__DIR__ . '/fixtures/pets-discriminator-openapi30.json');
        $types = new Types($contract, 'Pets');
        FixtureClient::loadFiles('Pets', iterator_to_array($types->files()));
        $dog = (object) ['pet_type' => 'canine', 'bark' => true];
        $cat = (object) ['pet_type' => 'feline', 'hunts' => true];
        $data = (object) ['pet' => $dog, 'choice' => $cat, 'pets' => [$dog, $cat], 'byName' => (object) ['Ada' => $dog]];
        $house = \Pets\DTOs\Household::hydrate($data);
        self::assertInstanceOf(\Pets\DTOs\Dog::class, $house->pet);
        self::assertInstanceOf(\Pets\DTOs\Cat::class, $house->choice);
        self::assertEquals($house->pet, $house->pets[0]);
        self::assertEquals($house->choice, $house->pets[1]);
        self::assertEquals($house->pet, $house->byName['Ada']);
        self::assertEquals($data, $house->payload());
        $house->pet->name = 'A';
        $this->expectException(ValidationException::class);
        $house->payload();
    }

    public function testWireConstantsSelectUnionMembersWithoutRepeatingTheirTags(): void
    {
        $branch = static fn (string $tag) => new Schema(Kind::Object, properties: [
            new PropertyDefinition('object', new Schema(Kind::String, enumValues: [$tag]), true),
        ]);
        $source = new Schema(Kind::OneOf, branches: [self::ref('Bank'), self::ref('Card')]);
        $types = new Types(self::contract([
            'Card' => $branch('card'),
            'Bank' => $branch('bank'),
            'Charge' => new Schema(Kind::Object, properties: [
                new PropertyDefinition('source', $source, true),
                new PropertyDefinition('history', new Schema(Kind::Array, items: $source), true),
                new PropertyDefinition('optional', new Schema(Kind::String, enumValues: ['optional']), false),
            ]),
        ]), 'Charges');
        $files = iterator_to_array($types->files());
        self::assertStringContainsString("Discriminator('object')", $files['src/DTOs/Charge.php']);
        self::assertStringContainsString("'card' =>", $types->response($source, 'Source'));
        FixtureClient::loadFiles('Charges', $files);
        self::assertSame('card', \Charges\DTOs\Card::OBJECT);
        self::assertFalse(property_exists(\Charges\DTOs\Card::class, 'object'));
        self::assertTrue(property_exists(\Charges\DTOs\Charge::class, 'optional'));

        $bank = (object) ['object' => 'bank'];
        $card = (object) ['object' => 'card'];
        $raw = (object) ['source' => $card, 'history' => [$bank, $card, $bank]];
        $charge = \Charges\DTOs\Charge::hydrate($raw);
        self::assertInstanceOf(\Charges\DTOs\Card::class, $charge->source);
        self::assertInstanceOf(\Charges\DTOs\Bank::class, $charge->history[0]);
        self::assertEquals($raw, $charge->payload());
        $this->expectException(\UnexpectedValueException::class);
        \Charges\DTOs\Charge::hydrate((object) ['source' => (object) ['object' => 'unknown']]);
    }

    public function testOnlyRequiredBidirectionalLiteralsBecomeConstants(): void
    {
        $status = new Schema(Kind::String, enumValues: ['active']);
        $contract = self::contract([
            'Status' => $status,
            'Record' => new Schema(Kind::Object, properties: [
                new PropertyDefinition('status', self::ref('Status'), true),
                new PropertyDefinition('optional', self::ref('Status'), false),
                new PropertyDefinition('nullable', new Schema(Kind::Reference, reference: 'Status', nullable: true), true),
                new PropertyDefinition('input', new Schema(Kind::String, enumValues: ['in'], writeOnly: true), true),
                new PropertyDefinition('output', new Schema(Kind::String, enumValues: ['out'], readOnly: true), true),
                new PropertyDefinition('version', new Schema(Kind::Integer, enumValues: [0]), true),
                new PropertyDefinition('archived', new Schema(Kind::Boolean, validation: ['const' => false]), true),
            ]),
        ]);
        $types = new Types($contract, 'FixedFields');
        FixtureClient::loadFiles('FixedFields', iterator_to_array($types->files()));
        self::assertSame('active', \FixedFields\DTOs\Record::STATUS);
        self::assertSame(0, \FixedFields\DTOs\Record::VERSION);
        self::assertFalse(\FixedFields\DTOs\Record::ARCHIVED);
        foreach (['optional', 'nullable', 'input', 'output'] as $name) {
            self::assertTrue(property_exists(\FixedFields\DTOs\Record::class, $name), $name);
        }
    }

    public function testTagsAreInferredIncludingMissingBooleanAndExpandableReferences(): void
    {
        $branch = static fn (string $tag, bool $old = false) => new Schema(Kind::Object, properties: [
            new PropertyDefinition('source-kind', new Schema(Kind::String, enumValues: [$tag]), true),
            ...($old ? [new PropertyDefinition('archived', new Schema(Kind::Boolean, validation: ['jsonSchema' => '{"enum":[true]}']), true)] : []),
        ]);
        $choice = new Schema(Kind::OneOf, branches: [
            new Schema(Kind::String), self::ref('Card'), self::ref('OldCard'), self::ref('Bank'),
        ]);
        $contract = self::contract([
            'Card' => $branch('card'), 'Bank' => $branch('bank'), 'OldCard' => $branch('card', true),
            'Order' => new Schema(Kind::Object, properties: [new PropertyDefinition('source', $choice, true)]),
        ]);
        $types = new Types($contract, 'Billing');
        FixtureClient::loadFiles('Billing', iterator_to_array($types->files()));
        $order = static fn (mixed $source) => \Billing\DTOs\Order::hydrate((object) ['source' => $source]);
        self::assertSame('a', $order('a')->source);
        self::assertInstanceOf(\Billing\DTOs\Bank::class, $order((object) ['source-kind' => 'bank'])->source);
        $card = (object) ['source-kind' => 'card'];
        self::assertInstanceOf(\Billing\DTOs\Card::class, $order($card)->source);
        $card->archived = true;
        self::assertInstanceOf(\Billing\DTOs\OldCard::class, $order($card)->source);
        $card->archived = null;
        $this->expectException(\UnexpectedValueException::class);
        $order($card);
    }

    public function testAnUntaggedAnyOfPreservesOverlappingNestedFields(): void
    {
        $branch = static fn (string $name) => new Schema(Kind::Object, properties: [
            new PropertyDefinition('shared', new Schema(Kind::Object, properties: [
                new PropertyDefinition($name, new Schema(Kind::String), true),
            ]), true),
        ]);
        $choice = new Schema(Kind::AnyOf, branches: [$branch('id'), $branch('name')]);
        $contract = self::contract(['Envelope' => new Schema(Kind::Object, properties: [
            new PropertyDefinition('choice', $choice, true),
        ])]);
        $types = new Types($contract, 'Overlap');
        FixtureClient::loadFiles('Overlap', iterator_to_array($types->files()));
        $data = (object) ['choice' => (object) ['shared' => (object) ['id' => '42', 'name' => 'Ana']]];
        self::assertEquals($data, \Overlap\DTOs\Envelope::hydrate($data)->payload());
    }

    public function testIndexedParametersAndFormsPreserveJsonListShape(): void
    {
        $list = new Schema(Kind::Array, items: new Schema(Kind::String));
        $item = new Schema(Kind::Object, properties: [
            new PropertyDefinition('codes', new Schema(Kind::AnyOf, branches: [$list, new Schema(Kind::String)]), true),
        ]);
        $data = new Schema(Kind::Object, properties: [
            new PropertyDefinition('items', new Schema(Kind::Array, items: $item), true),
        ]);
        $types = new Types(self::contract(['Body' => $data]), 'Catalog');
        $types->form($data, 'CreateBody', ['items' => 'nested']);
        $types->parameterGroup('query', [
            new ParameterDefinition('ids', 'query', $list, true, new ParameterSerialization('form', false)),
            new ParameterDefinition('fields', 'query', $list, true, new ParameterSerialization('deepObject', true)),
        ], 'Products\Get');
        FixtureClient::loadFiles('Catalog', iterator_to_array($types->files()));
        $query = new \Catalog\Query\Products\Get();
        $query->ids = new \Catalog\Collections\Strings(['a,b', 'x y']);
        $query->fields = new \Catalog\Collections\StringMap(['name', 'type']);
        self::assertSame('ids=a%2Cb,x%20y&fields%5B0%5D=name&fields%5B1%5D=type', (string) $query);
        $body = new \Catalog\DTOs\CreateBody();
        $item = new \Catalog\DTOs\CreateBody\Items\Item();
        $item->codes = new \Catalog\Collections\StringMap(['a', 'b']);
        $body->items = new \Catalog\Collections\CreateBody\Items([$item]);
        self::assertSame('items[0][codes][0]=a&items[0][codes][1]=b', urldecode(FormSerializer::serialize($body->payload())));
        $data = (object) ['items' => [(object) ['codes' => ['a', 'b']]]];
        self::assertEquals($data, \Catalog\DTOs\Body::hydrate($data)->payload());
    }

    public function testHeaderGroupsOnlyApplyTheConstraintsOfTheirOwnRoute(): void
    {
        $make = static fn (string $id, int $min) => new OperationDefinition($id, 'GET', "/$id", [
            new ParameterDefinition('X-Code', 'header', new Schema(Kind::String, validation: ['minLength' => $min]), true),
        ], null, [new ResponseDefinition('200', null, null)]);
        $contract = new ApiContract('Shop', [], [], [$make('list', 3), $make('read', 3), $make('query', 4)]);
        $files = (new \SDKGenerator\Generator\Compiler('Shop', 'example/shop'))->files($contract);
        FixtureClient::loadFiles('Shop', iterator_to_array($files));
        $headers = new \Shop\Headers\Read\Get(['X-Code' => 'abc']);
        self::assertSame(['X-Code' => 'abc'], $headers->toArray());
        $this->expectException(ValidationException::class);
        (new \Shop\Headers\Query\Get(['X-Code' => 'abc']))->toArray();
    }

    public function testRecursiveObjectIntersectionTerminates(): void
    {
        $node = static fn (string $name) => new Schema(Kind::Object, properties: [
            new PropertyDefinition('next', self::ref($name), false),
        ]);
        $contract = self::contract([
            'Left' => $node('Left'), 'Right' => $node('Right'),
            'Both' => new Schema(Kind::AllOf, branches: [self::ref('Left'), self::ref('Right')]),
        ]);
        $i = 0;
        foreach ((new Types($contract, 'Recursive'))->files() as $_) {
            self::assertLessThanOrEqual(4, ++$i);
        }
    }

    public function testNamedUnionOwnsItsInlineMemberRegardlessOfTheFirstCaller(): void
    {
        $record = new Schema(Kind::Object, properties: [new PropertyDefinition('id', new Schema(Kind::Integer), true)]);
        $choice = new Schema(Kind::AnyOf, branches: [$record, new Schema(Kind::String)]);
        $contract = self::contract(['billing.payment' => $choice]);
        foreach (['Orders\Post', 'Receipts\Get\Response200'] as $path) {
            $types = new Types($contract, 'Shop');
            $types->type(self::ref('billing.payment'), 'Payment', $path);
            self::assertSame(['src/DTOs/Billing/Payment/Option1.php'], array_keys(iterator_to_array($types->files())));
        }
    }

    public function testAUnionCannotPointStraightBackToItself(): void
    {
        $contract = self::contract([
            'Loop' => new Schema(Kind::AnyOf, branches: [self::ref('Loop'), new Schema(Kind::Integer)]),
        ]);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Recursive union');
        (new Types($contract, 'Cycle'))->type(self::ref('Loop'), 'Loop');
    }

    public function testAReferenceCycleWithoutAnObjectFailsAtCompileTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cyclic schema alias');
        new Types(self::contract(['A' => self::ref('B'), 'B' => self::ref('A')]), 'Cycle');
    }
}
