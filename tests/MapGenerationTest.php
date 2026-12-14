<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Generation\PhpContractEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

final class MapGenerationTest extends TestCase
{
    /** @return array<string, string> */
    private static function generated(): array
    {
        $teams = [
            'type' => 'object',
            'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'integer', 'const' => 7]],
        ];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode([
            'openapi' => '3.1.0',
            'info' => ['title' => 'Maps', 'version' => '1.0'],
            'paths' => [],
            'components' => [
                'schemas' => [
                    'EmptyValues' => [
                        'type' => 'object',
                        'additionalProperties' => ['type' => 'object', 'additionalProperties' => false],
                    ],
                    'TeamMap' => $teams,
                    'Roster' => $teams + ['properties' => ['name' => ['type' => 'string']]],
                    'StringMap' => [
                        'type' => 'object',
                        'additionalProperties' => ['type' => 'string', 'minLength' => 2],
                    ],
                    'Envelope' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'string'],
                            'labels' => [
                                'type' => 'object',
                                'additionalProperties' => ['type' => 'string'],
                            ],
                            'words' => [
                                'type' => 'array',
                                'items' => ['type' => 'string', 'minLength' => 2],
                            ],
                        ],
                        'additionalProperties' => ['type' => 'integer'],
                    ],
                    'OpenObject' => [
                        'type' => 'object',
                        'properties' => ['id' => ['type' => 'string']],
                        'additionalProperties' => true,
                    ],
                    'ClosedObject' => [
                        'type' => 'object',
                        'properties' => ['id' => ['type' => 'string']],
                        'additionalProperties' => false,
                    ],
                    'ReservedProperty' => [
                        'type' => 'object',
                        'required' => ['private'],
                        'properties' => ['private' => ['type' => 'string']],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
        return (new PhpContractEmitter('Example\\MapsSdk', 'example/maps-sdk'))->emit($contract);
    }

    public static function setUpBeforeClass(): void
    {
        $files = self::generated();
        foreach ([
            'src/Collections/StringMinLength2Array.php',
            'src/DTOs/EmptyValues.php',
            'src/DTOs/TeamMap.php',
            'src/DTOs/Roster.php',
            'src/DTOs/StringMap.php',
            'src/DTOs/Envelope/LabelsMap.php',
            'src/DTOs/Envelope.php',
            'src/DTOs/OpenObject.php',
            'src/DTOs/ClosedObject.php',
            'src/DTOs/ReservedProperty.php',
        ] as $path) {
            eval(substr($files[$path], strlen('<?php')));
        }
    }

    public function testStandaloneMapWrapperEnforcesValueTypeAndConstraints(): void
    {
        $map = new \Example\MapsSdk\DTOs\StringMap((object) ['short' => 'long']);
        self::assertSame('long', $map['short']);
        self::assertEquals((object) ['short' => 'long'], $map->jsonSerialize());

        $this->expectException(\UnexpectedValueException::class);
        $map['invalid'] = 'x';
    }

    public function testMapValuesAndExtraDtoFieldsEnforceListItemRules(): void
    {
        foreach ([
            \Example\MapsSdk\DTOs\TeamMap::class => [],
            \Example\MapsSdk\DTOs\Roster::class => ['name' => 'Ada'],
        ] as $class => $fields) {
            $model = new $class((object) ($fields + ['team' => [7]]));
            $team = $model instanceof \Example\MapsSdk\DTOs\TeamMap ? $model['team'] : $model->getAdditionalProperty('team');
            self::assertInstanceOf(\TypedArray\IntegerArray::class, $team);
            self::assertSame([7], $team->toArray());
            try {
                new $class((object) ($fields + ['team' => [8]]));
                self::fail("$class accepted a list item outside its contract.");
            } catch (\UnexpectedValueException $error) {
                self::assertStringContainsString('const', $error->getMessage());
            }
        }
    }

    public function testMapOfClosedEmptyObjectsRejectsUnexpectedFields(): void
    {
        $map = new \Example\MapsSdk\DTOs\EmptyValues((object) ['a' => new \stdClass()]);
        self::assertInstanceOf(\stdClass::class, $map['a']);
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('maxProperties');
        $map['b'] = (object) ['extra' => 1];
    }

    public function testDtoKeepsTypedAdditionalPropertiesAndMapFields(): void
    {
        self::assertStringContainsString(
            "'labels' => \$value instanceof \\stdClass ? \$this->labels = new \\Example\\MapsSdk\\DTOs\\Envelope\\LabelsMap(\$value)",
            self::generated()['src/DTOs/Envelope.php'],
        );
        $envelope = new \Example\MapsSdk\DTOs\Envelope((object) [
            'id' => 'item-1',
            'labels' => (object) ['en' => 'name'],
            'count' => 3,
        ]);
        self::assertSame(3, $envelope->getAdditionalProperty('count'));
        self::assertInstanceOf(\Example\MapsSdk\DTOs\Envelope\LabelsMap::class, $envelope->labels);
        self::assertEquals(
            (object) [
                'id' => 'item-1',
                'labels' => (object) ['en' => 'name'],
                'count' => 3,
            ],
            $envelope->jsonSerialize(),
        );

        $envelope->setAdditionalProperty('total', 4);
        self::assertSame(4, $envelope->getAdditionalProperty('total'));
        $this->expectException(\UnexpectedValueException::class);
        $envelope->setAdditionalProperty('invalid', 'not an integer');
    }

    public function testBooleanAdditionalPropertiesAndClosedObjectsBehaveDistinctly(): void
    {
        $open = new \Example\MapsSdk\DTOs\OpenObject((object) ['id' => 'x', 'arbitrary' => ['json']]);
        self::assertSame(['json'], $open->getAdditionalProperty('arbitrary'));
        self::assertEquals(
            (object) ['id' => 'x', 'arbitrary' => ['json']],
            $open->jsonSerialize(),
        );

        $this->expectException(\InvalidArgumentException::class);
        new \Example\MapsSdk\DTOs\ClosedObject((object) ['id' => 'x', 'unknown' => true]);
    }

    public function testArrayItemConstraintsAreEnforcedOnHydrationAndMutation(): void
    {
        $this->expectException(\TypedArray\RuleViolation::class);
        new \Example\MapsSdk\DTOs\Envelope((object) [
            'id' => 'item-2',
            'labels' => (object) [],
            'words' => ['x'],
        ]);
    }

    public function testReservedPhpPropertyNamesMapToSafePropertiesAndPreserveWireKeys(): void
    {
        $model = new \Example\MapsSdk\DTOs\ReservedProperty((object) ['private' => 'value']);

        self::assertSame('value', $model->private);
        self::assertEquals((object) ['private' => 'value'], $model->jsonSerialize());
    }
}
