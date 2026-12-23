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
        self::assertCount(2, preg_grep('~^src/DTO/Snippet~', array_keys($after)));
        foreach ($after as $file => $source) {
            self::assertSame($before[$file] ?? null, $source, $file);
        }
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
