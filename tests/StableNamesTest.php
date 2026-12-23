<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Contract\{ApiContract, OperationDefinition, ParameterDefinition, ResponseDefinition, SchemaDefinition, SchemaKind};
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;

/** Removing a route must not renumber the models used by unrelated resources. */
final class StableNamesTest extends TestCase
{
    public function testRemovingOrReorderingARepeatedRamlSchemaLeavesOtherResourcesIntact(): void
    {
        $first = self::route('recommendations', 'name');
        $second = self::route('metrics', 'name');
        $third = self::route('preprints', 'title');
        $before = self::package($first . $second . $third);
        $after = self::package($third . $second);
        self::assertArrayHasKey('src/Api/RecommendationsApi.php', $before);
        self::assertArrayNotHasKey('src/Api/RecommendationsApi.php', $after);
        self::assertArrayHasKey('src/Api/PreprintsApi.php', $after);
        self::assertCount(2, preg_grep('~^src/DTOs/Snippet~', array_keys($after)));
        foreach ($after as $file => $source) {
            self::assertSame($before[$file] ?? null, $source, $file);
        }
    }

    public function testNamedSchemasKeepTheirHierarchyAndInlineRecordsFollowTheRoute(): void
    {
        $content = static fn (array $schema): array => ['content' => ['application/json' => ['schema' => $schema]]];
        $order = $content(['$ref' => '#/components/schemas/shop.sales__Order']);
        $item = ['type' => 'object', 'properties' => ['sku' => ['type' => 'string']]];
        $write = [
            'requestBody' => $content(['type' => 'object', 'properties' => ['item' => $item]]),
            'responses' => [200 => ['description' => 'ok'] + $content($item)],
        ];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Shop', 'version' => '1'],
            'components' => ['schemas' => ['shop.sales__Order' => $item]],
            'paths' => [
                '/orders' => ['get' => ['responses' => [200 => ['description' => 'ok'] + $order]]],
                '/archive' => ['post' => ['requestBody' => $order, 'responses' => [204 => ['description' => 'ok']]]],
                '/v1/orders/{id}' => [
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                    'put' => $write,
                    'patch' => $write,
                ],
            ],
        ]);
        $files = iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        $dtos = preg_grep('~^src/DTOs/~', array_keys($files));
        self::assertEqualsCanonicalizing([
            'src/DTOs/Shop/Sales/Order.php',
            'src/DTOs/V1/Orders/ById/Put.php',
            'src/DTOs/V1/Orders/ById/Put/Item.php',
            'src/DTOs/V1/Orders/ById/Put/Response200.php',
            'src/DTOs/V1/Orders/ById/Patch.php',
            'src/DTOs/V1/Orders/ById/Patch/Item.php',
            'src/DTOs/V1/Orders/ById/Patch/Response200.php',
        ], $dtos);
        foreach (['Orders', 'Archive'] as $resource) {
            self::assertStringContainsString('use \Example\Shop\DTOs\Shop\Sales\Order;', $files["src/Api/{$resource}Api.php"]);
        }
    }

    public function testSchemaSegmentsSurvivePointerDecodingAndMergedContractPrefixes(): void
    {
        $item = ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Example', 'version' => '1'],
            'components' => ['schemas' => [
                'lo/que/sea/SetupIntents' => $item,
                'MarketAnalyticsApiapi__schema__ranges__DateRangeSchema__1' => $item,
                'ApiTypesV1' => $item,
            ]],
            'paths' => ['/intents' => ['get' => ['responses' => [
                200 => ['description' => 'ok', 'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/lo~1que~1sea~1SetupIntents'],
                ]]],
            ]]]],
        ]);
        $files = iterator_to_array((new Compiler('Example\Shop', 'example/shop'))->files($contract));
        self::assertArrayHasKey('src/DTOs/ApiTypesV1.php', $files);
        self::assertArrayHasKey('src/DTOs/MarketAnalyticsApi/Ranges/DateRangeSchema1.php', $files);
        self::assertArrayHasKey('src/DTOs/Lo/Que/Sea/SetupIntents.php', $files);
        self::assertStringContainsString('use \Example\Shop\DTOs\Lo\Que\Sea\SetupIntents;', $files['src/Api/IntentsApi.php']);
    }

    public function testRemovingAnUnrelatedEnumOrAQueryOwnerKeepsTheFieldType(): void
    {
        $mode = new SchemaDefinition(SchemaKind::String, enumValues: ['always', 'never']);
        $list = new SchemaDefinition(SchemaKind::Array, items: clone $mode);
        $get = static fn (string $name, string $field, SchemaDefinition $type): OperationDefinition =>
            new OperationDefinition($name, 'GET', '/' . $name,
                [new ParameterDefinition($field, 'query', $type, false)],
                null, [new ResponseDefinition('204', null, null)]);
        $tax = $get('tax', 'include_tax', $mode);
        $first = $get('first', 'allow_redirects', $list);
        $second = $get('second', 'allow_redirects', $list);
        $scalar = $get('single', 'allow_redirects',
            new SchemaDefinition(SchemaKind::String, enumValues: ['never', 'always']));
        $compiler = new Compiler('Example\Shop', 'example/shop');
        $compile = static fn (array $ops): array =>
            iterator_to_array($compiler->files(new ApiContract('Shop', [], [], $ops)));

        $full = $compile([$tax, $first, $second, $scalar]);
        $reduced = $compile([$second]);
        $enum = 'src/Enums/AllowRedirects.php';
        self::assertArrayHasKey('src/Enums/IncludeTax.php', $full);
        self::assertCount(2, preg_grep('~^src/Enums/~', array_keys($full)));
        self::assertSame($full[$enum], $reduced[$enum]);
        self::assertArrayNotHasKey('src/Enums/IncludeTax.php', $reduced);
    }

    private static function route(string $path, string $field): string
    {
        return <<<RAML
            /$path/{type}/{id}:
              uriParameters:
                type: string
                id: string
              get:
                responses:
                  200:
                    body:
                      application/json:
                        type: |
                          {"type":"object","properties":{"a":{"title":"Snippet","type":"object","properties":{"$field":{"type":"string"}}},"b":{"\$ref":"#/properties/a"}}}

            RAML;
    }

    /** @return array<string,string> */
    private static function package(string $paths): array
    {
        $raml = "#%RAML 1.0\ntitle: Journal\nbaseUri: https://journal.example\n$paths";
        $document = (new Source())->decode($raml);
        $api = (new SpecificationNormalizer())->fromDocument($document);
        return iterator_to_array((new Compiler('Example\Journal', 'example/journal'))->files($api));
    }
}
