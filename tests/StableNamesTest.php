<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Source;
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
