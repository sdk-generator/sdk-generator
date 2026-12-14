<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * A list is a typed-array class. A list of a scalar without rules is one of typed-array's own classes. A list of a generated
 * class lives in the same path as its item, under Collections, and is named after it, so two lists never clash and every list
 * of the same item is one class. A list of a scalar with numeric rules is named after its type and rules
 * (`StringMaxLength3Array`). Item rules typed-array checks are the class's `$item_rules`; list rules (minItems,
 * uniqueItems...) and item rules it does not check (`format`, with format validation on) are rules of the property that holds
 * the list.
 */
final class CollectionPlacementTest extends TestCase
{
    /** @var array<string, string> */
    private static array $files;

    public static function setUpBeforeClass(): void
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Lists API', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.test']],
            'paths' => [],
            'components' => ['schemas' => [
                'Customer' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]],
                'NullableCode' => ['type' => ['string', 'null'], 'pattern' => '^[A-Z]{2}$'],
                'Order' => ['type' => 'object', 'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['open', 'paid']],
                    'lines' => ['type' => 'object', 'properties' => ['sku' => ['type' => 'string']]],
                ]],
                'Book' => ['type' => 'object', 'properties' => [
                    'buyers' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Customer'], 'minItems' => 1],
                    'readers' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Customer'], 'uniqueItems' => true],
                    'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'codes' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 3]],
                    'emails' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 50, 'format' => 'email']],
                    'statuses' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['new', 'old']]],
                    'floor_number' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => -2]],
                    'zip_codes' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[0-9]{5}$']],
                    'shelves' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Customer']]],
                    'nullable_codes' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/NullableCode']],
                    'nested_mixed' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => new \stdClass()]],
                ]],
                'Shop' => ['type' => 'object', 'properties' => [
                    'clients' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Customer']],
                ]],
            ]],
        ];
        $contract = (new SpecificationNormalizer(true))->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
        self::$files = (new PhpExecutableEmitter('Lists\\Sdk', 'example/lists-sdk'))->emit($contract);
    }

    public function testAListOfAClassLivesWhereItsItemDoesAndIsSharedByEveryList(): void
    {
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\CustomerArray $buyers {', self::$files['src/DTOs/Book.php']);
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\CustomerArray $readers {', self::$files['src/DTOs/Book.php']);
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\CustomerArray $clients;', self::$files['src/DTOs/Shop.php']);
        $list = self::$files['src/Collections/CustomerArray.php'];
        self::assertStringContainsString('namespace Lists\\Sdk\\Collections;', $list);
        self::assertStringContainsString('final class CustomerArray extends \\TypedArray\\TypedArray', $list);
        self::assertStringContainsString('protected string $expected_type = \\Lists\\Sdk\\DTOs\\Customer::class;', $list);
        self::assertStringContainsString('/** @extends \\TypedArray\\TypedArray<\\Lists\\Sdk\\DTOs\\Customer> */', $list);
        self::assertStringNotContainsString('rules', $list, 'minItems and uniqueItems belong to the properties');
        self::assertSame(1, count(array_filter(array_keys(self::$files), static fn (string $path): bool => str_starts_with($path, 'src/Collections/') && str_ends_with($path, 'CustomerArray.php'))));
    }

    public function testAListOfAScalarWithoutRulesIsTheLibraryClass(): void
    {
        self::assertStringContainsString('public \\TypedArray\\StringArray $tags;', self::$files['src/DTOs/Book.php']);
        self::assertArrayNotHasKey('src/Collections/StringCollection.php', self::$files);
    }

    public function testItemRulesTypedArrayChecksAreItsItemRules(): void
    {
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\StringMaxLength3Array $codes;', self::$files['src/DTOs/Book.php']);
        self::assertStringContainsString("protected array \$item_rules = [\n    'maxLength' => 3,\n];", self::$files['src/Collections/StringMaxLength3Array.php']);
    }

    public function testAListOfListsLivesWhereItsItemDoesAndAListOfAScalarWithRulesIsNamedAfterThem(): void
    {
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\CustomerArrayArray $shelves;', self::$files['src/DTOs/Book.php']);
        self::assertStringContainsString('protected string $expected_type = \\Lists\\Sdk\\Collections\\CustomerArray::class;', self::$files['src/Collections/CustomerArrayArray.php']);
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\IntegerMinimumMinus2Array $floor_number;', self::$files['src/DTOs/Book.php']);
        // A rule that cannot be part of a name (a pattern) names the list after the property that first declares it.
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\ZipCodesArray $zip_codes;', self::$files['src/DTOs/Book.php']);
    }

    public function testAListOfAnEnumLivesWhereTheEnumDoes(): void
    {
        self::assertArrayHasKey('src/Enums/StatusesEnum.php', self::$files);
        self::assertStringContainsString('public \\Lists\\Sdk\\Collections\\StatusesEnumArray $statuses;', self::$files['src/DTOs/Book.php']);
        self::assertStringContainsString('protected string $expected_type = \\Lists\\Sdk\\Enums\\StatusesEnum::class;', self::$files['src/Collections/StatusesEnumArray.php']);
    }

    public function testListRulesAndItemFormatsAreRulesOfTheProperty(): void
    {
        $book = self::$files['src/DTOs/Book.php'];
        self::assertStringContainsString("'buyers' => [\n        'minItems' => 1,", $book);
        self::assertStringContainsString("'readers' => [\n        'uniqueItems' => true,", $book);
        self::assertStringContainsString("'format' => 'email'", $book);
        self::assertStringNotContainsString("'maxLength' => 50", $book);
        self::assertStringContainsString("'maxLength' => 50", self::$files['src/Collections/StringMaxLength50Array.php']);
        self::assertStringNotContainsString('format', self::$files['src/Collections/StringMaxLength50Array.php']);
    }

    public function testTheGeneratedListsRefuseWhatTheContractRefuses(): void
    {
        foreach (['src/DTOs/Customer.php', 'src/Collections/CustomerArray.php', 'src/Collections/StringMaxLength3Array.php',
            'src/Collections/StringMaxLength50Array.php', 'src/Enums/StatusesEnum.php', 'src/Collections/StatusesEnumArray.php',
            'src/Collections/NullableCodesArray.php',
            'src/DTOs/Book.php'] as $path) {
            eval(substr(self::$files[$path], strlen('<?php')));
        }
        $book = new \Lists\Sdk\DTOs\Book((object) ['buyers' => [(object) ['id' => 'c1']], 'codes' => ['ES'], 'emails' => ['ada@example.test']]);
        self::assertInstanceOf(\Lists\Sdk\Collections\CustomerArray::class, $book->buyers);
        self::assertSame('ES', $book->codes[0]);
        $statuses = (new \Lists\Sdk\DTOs\Book((object) ['statuses' => ['new', 'old']]))->statuses;
        self::assertSame(\Lists\Sdk\Enums\StatusesEnum::from('new'), $statuses[0]);
        try {
            $statuses[] = 'new';
            self::fail('A scalar was appended to a list of enum cases.');
        } catch (\TypeError) {
            self::assertCount(2, $statuses);
        }
        $collections = new \Lists\Sdk\DTOs\Book((object) ['nullable_codes' => [null, 'ES'], 'nested_mixed' => [[1, 'value'], []]]);
        self::assertSame([null, 'ES'], $collections->nullable_codes->toArray());
        self::assertSame([[1, 'value'], []], $collections->nested_mixed->toArray());
        self::assertJsonStringEqualsJsonString('{"nullable_codes":[null,"ES"],"nested_mixed":[[1,"value"],[]]}', $collections->toJsonForRequest());
        try {
            $collections->nullable_codes[] = 'Spain';
            self::fail('A list item outside the referenced pattern was accepted.');
        } catch (\TypedArray\RuleViolation $error) {
            self::assertStringContainsString('pattern', $error->getMessage());
        }
        try {
            new \Lists\Sdk\DTOs\Book((object) ['nested_mixed' => [42]]);
            self::fail('A scalar was accepted as an inner list.');
        } catch (\UnexpectedValueException $error) {
            self::assertStringContainsString('array', $error->getMessage());
        }

        try {
            $book->codes[] = 'SPAIN';
            self::fail('An item longer than maxLength was accepted.');
        } catch (\TypedArray\RuleViolation $error) {
            self::assertStringContainsString('maxLength 3', $error->getMessage());
        }
        try {
            new \Lists\Sdk\DTOs\Book((object) ['emails' => ['not an email']]);
            self::fail('An item that is not an email was accepted.');
        } catch (\UnexpectedValueException $error) {
            self::assertStringContainsString('format', $error->getMessage());
        }
        $this->expectException(\UnexpectedValueException::class);
        new \Lists\Sdk\DTOs\Book((object) ['buyers' => []]);
    }
}
