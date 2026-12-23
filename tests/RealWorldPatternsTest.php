<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Patterns found by generating from real public APIs (PokeAPI, weather.gov, Wikimedia, met.no).
 */
final class RealWorldPatternsTest extends TestCase
{
    private static int $count = 0;

    public function testASwaggerDocumentWithoutAHostIsServedWhereTheCallerSays(): void
    {
        $swagger = json_encode([
            'swagger' => '2.0', 'info' => ['title' => 'Host less', 'version' => '1'], 'basePath' => '/weatherapi',
            'paths' => ['/status' => ['get' => ['operationId' => 'status', 'produces' => ['application/json'], 'responses' => ['200' => ['description' => 'ok', 'schema' => ['type' => 'string']]]]]],
        ], JSON_THROW_ON_ERROR);
        try {
            (new SpecificationNormalizer())->fromJson($swagger);
            self::fail('Without a server the document names no host.');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $contract = (new SpecificationNormalizer(false, false, 'https://api.example.org'))->fromJson($swagger);
        self::assertSame(['https://api.example.org/weatherapi'], $contract->servers);
    }
}
