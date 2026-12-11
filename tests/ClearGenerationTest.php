<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Runtime\Clear;
use SDKGenerator\Runtime\OneOf;
use PHPUnit\Framework\TestCase;

/**
 * A field that is a value or "" (`anyOf: [{maxLength: 5}, {enum: [""]}]`) is the value's type or `Clear`: the "" is an order
 * to empty the field, not a value of it. Only the shape of the schema decides it, whatever the API.
 */
final class ClearGenerationTest extends TestCase
{
    private const string NS = 'Example\\Clearing';
    private const array EMPTY = ['type' => 'string', 'enum' => ['']];

    /** @var array<string, string> */
    private static array $files;

    public static function setUpBeforeClass(): void
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Clear API', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.test']],
            'paths' => ['/customers' => ['post' => [
                'operationId' => 'createCustomer',
                'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Customer']]]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Customer']]]]],
            ]]],
            'components' => ['schemas' => [
                'Address' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string', 'minLength' => 2]], 'required' => ['city']],
                'Customer' => ['type' => 'object', 'properties' => [
                    'business_name' => ['anyOf' => [['type' => 'string', 'maxLength' => 5], self::EMPTY]],
                    'address' => ['anyOf' => [['$ref' => '#/components/schemas/Address'], self::EMPTY]],
                    'shipping' => ['anyOf' => [['$ref' => '#/components/schemas/Address'], self::EMPTY, ['type' => 'null']]],
                    'note' => ['oneOf' => [['type' => 'string'], ['const' => '']]],
                    'alias' => ['oneOf' => [['type' => 'string', 'minLength' => 1], self::EMPTY]],
                    'limit' => ['anyOf' => [['type' => 'integer'], ['$ref' => '#/components/schemas/Address'], self::EMPTY]],
                    'tax_exempt' => ['type' => 'string', 'enum' => ['', 'exempt', 'none']],
                    'code' => ['anyOf' => [['type' => 'integer'], ['type' => 'string', 'enum' => [''], 'maxLength' => 0]]],
                ]],
            ]],
        ];
        self::$files = (new PhpExecutableEmitter(self::NS, 'example/clearing'))->emit(
            (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR)),
        );
    }

    private static function customer(): string
    {
        return self::$files['src/DTOs/Customer.php'];
    }

    public function testAValueOrEmptyIsTheValueTypeOrClearWithoutAUnionClass(): void
    {
        self::assertStringContainsString('public string|\\SDKGenerator\\Runtime\\Clear $business_name', self::customer());
        self::assertStringContainsString('public \\Example\\Clearing\\DTOs\\Address|\\SDKGenerator\\Runtime\\Clear $address;', self::customer());
        self::assertStringContainsString('public \\Example\\Clearing\\DTOs\\Address|\\SDKGenerator\\Runtime\\Clear|null $shipping;', self::customer());
        self::assertSame([], array_filter(array_keys(self::$files), static fn (string $path): bool => preg_match('/(BusinessName|Address|Shipping)\w*(Variant|AnyOf|OneOf)/', $path) === 1));
    }

    public function testTheRestOfAUnionStaysAUnion(): void
    {
        self::assertMatchesRegularExpression('/public \\\\Example\\\\Clearing\\\\DTOs\\\\Customer\\\\LimitDTO\|\\\\SDKGenerator\\\\Runtime\\\\Clear \$limit;/', self::customer());
    }

    public function testOtherSchemasAreLeftAsTheyWere(): void
    {
        // "" among other values is one case of an enum; "" with a rule of its own is not only the empty string.
        self::assertMatchesRegularExpression('/public \\\\Example\\\\Clearing\\\\Enums\\\\TaxExemptEnum \$tax_exempt;/', self::customer());
        self::assertStringContainsString("case Empty_ = '';", self::$files['src/Enums/TaxExemptEnum.php']);
        self::assertStringNotContainsString('Clear $code', self::customer());
    }

    public function testTheSdkSendsAndReadsClear(): void
    {
        $directory = sys_get_temp_dir() . '/clear-sdk-' . bin2hex(random_bytes(6));
        foreach (self::$files as $path => $content) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $content);
        }
        $loader = static function (string $class) use ($directory): void {
            if (str_starts_with($class, self::NS . '\\') && is_file($file = "$directory/src/" . str_replace('\\', '/', substr($class, strlen(self::NS) + 1)) . '.php')) {
                require $file;
            }
        };
        spl_autoload_register($loader);
        try {
            $class = self::NS . '\\DTOs\\Customer';
            $customer = new $class();
            $customer->business_name = Clear::Value;
            $customer->address = Clear::Value;
            self::assertEquals((object) ['business_name' => '', 'address' => ''], json_decode(json_encode($customer->jsonSerializeForRequest(), JSON_THROW_ON_ERROR)));

            $read = new $class((object) ['business_name' => '', 'address' => '', 'shipping' => null, 'note' => 'kept', 'alias' => '']);
            self::assertSame(Clear::Value, $read->business_name);
            self::assertSame(Clear::Value, $read->address);
            self::assertNull($read->shipping);
            self::assertInstanceOf(OneOf::class, $read->note);
            self::assertSame('kept', $read->note->jsonSerialize());
            self::assertSame('', $read->alias->jsonSerialize());
            try {
                new $class((object) ['note' => '']);
                self::fail('An empty string fits both oneOf branches.');
            } catch (\UnexpectedValueException $error) {
                self::assertStringContainsString('found 2', $error->getMessage());
            }
            $read = new $class((object) ['business_name' => 'ACME', 'address' => (object) ['city' => 'Rome']]);
            self::assertSame('ACME', $read->business_name);
            self::assertInstanceOf(self::NS . '\\DTOs\\Address', $read->address);

            $this->expectException(\UnexpectedValueException::class);
            $customer->business_name = 'Too long';
        } finally {
            spl_autoload_unregister($loader);
        }
    }
}
