<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\ResponseHeaderSupport;
use PHPUnit\Framework\TestCase;

/** Parse the response headers supported by the contract reader. */
final class ResponseHeadersGenerationTest extends TestCase
{
    private static int $loaded = 0;

    private const OPENAPI_HEADERS = [
        'X-Rate-Limit' => ['required' => true, 'schema' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000]],
        'X-Ratio' => ['schema' => ['type' => 'number']],
        'X-Cursor' => ['schema' => ['type' => 'string', 'maxLength' => 8]],
        'X-Admin' => ['schema' => ['type' => 'boolean']],
        'X-Tags' => ['schema' => ['type' => 'array', 'items' => ['type' => 'string']]],
        'X-Level' => ['schema' => ['type' => 'string', 'enum' => ['low', 'high']]],
        'X-Alias' => ['$ref' => '#/components/headers/Remaining'],
        'Content-Type' => ['schema' => ['type' => 'string']],
        'X-Meta' => ['schema' => ['type' => 'object']],
    ];

    /** @return iterable<string, array{array<string, mixed>, ?array<string, mixed>}> */
    public static function headerSpecs(): iterable
    {
        yield 'integer' => [['schema' => ['type' => 'integer']], ['type' => 'integer']];
        yield 'required with rules' => [['required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9]], ['type' => 'integer', 'required' => true, 'rules' => ['minimum' => 1, 'maximum' => 9]]];
        yield 'string rules' => [['schema' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 4, 'pattern' => '^a']], ['type' => 'string', 'rules' => ['minLength' => 2, 'maxLength' => 4, 'pattern' => '^a']]];
        yield 'enum' => [['schema' => ['type' => 'string', 'enum' => ['a', 'b']]], ['type' => 'string', 'rules' => ['enum' => ['a', 'b']]]];
        yield 'boolean' => [['schema' => ['type' => 'boolean']], ['type' => 'boolean']];
        yield 'list of numbers' => [['schema' => ['type' => 'array', 'items' => ['type' => 'number']]], ['type' => 'array', 'items' => 'number']];
        yield 'swagger style' => [['type' => 'integer', 'minimum' => 0], ['type' => 'integer', 'rules' => ['minimum' => 0]]];
        yield 'object' => [['schema' => ['type' => 'object']], null];
        yield 'nested list' => [['schema' => ['type' => 'array', 'items' => ['type' => 'array']]], null];
        yield 'type union' => [['schema' => ['type' => ['string', 'null']]], null];
        yield 'content instead of schema' => [['content' => ['application/json' => ['schema' => ['type' => 'string']]]], null];
        yield 'pipes list' => [['type' => 'array', 'items' => ['type' => 'string'], 'collectionFormat' => 'pipes'], null];
        yield 'nothing declared' => [['description' => 'only text'], null];
        yield 'bad minimum ignored' => [['schema' => ['type' => 'integer', 'minimum' => 'x']], ['type' => 'integer']];
    }

    /**
     * @param array<string, mixed> $header
     * @param ?array<string, mixed> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('headerSpecs')]
    public function testHeaderObjectsMapToRuntimeSpecifications(array $header, ?array $expected): void
    {
        self::assertSame($expected, ResponseHeaderSupport::spec($header));
    }
}
