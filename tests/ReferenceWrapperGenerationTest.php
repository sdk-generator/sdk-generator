<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Two patterns real specifications use (Frankfurter's, for one): a default beside a reference written as a
 * one-branch `allOf`, and a `propertyNames` that points at an enum.
 */
final class ReferenceWrapperGenerationTest extends TestCase
{
    /** @param array<string, mixed> $override Replaces schemas by name. */
    private static function spec(string $version, array $override = []): string
    {
        $schemas = $override + [
            'Currency' => ['type' => 'string', 'enum' => ['EUR', 'USD', 'GBP']],
            'CurrencyIn' => ['allOf' => [['$ref' => '#/components/schemas/Currency']], 'default' => 'EUR'],
            // `propertyNames` is JSON Schema 2020-12: OpenAPI 3.1 has it, 3.0 does not.
            'Rates' => ['type' => 'object', 'additionalProperties' => ['type' => 'number']]
                + (str_starts_with($version, '3.1') ? ['propertyNames' => ['$ref' => '#/components/schemas/Currency']] : []),
        ];
        return json_encode([
            'openapi' => $version,
            'info' => ['title' => 'Rates', 'version' => '1'],
            'servers' => [['url' => 'https://rates.example.com']],
            'paths' => ['/latest' => ['get' => [
                'operationId' => 'latest',
                'parameters' => [['name' => 'base', 'in' => 'query', 'schema' => ['$ref' => '#/components/schemas/CurrencyIn']]],
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Rates']]]]],
            ]]],
            'components' => ['schemas' => $schemas],
        ], JSON_THROW_ON_ERROR);
    }

    public function testAReferenceWithAnotherAssertionBesideItIsStillRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SpecificationNormalizer())->fromJson(self::spec('3.0.3', [
            'Currency' => ['type' => 'string'],
            'CurrencyIn' => ['allOf' => [['$ref' => '#/components/schemas/Currency']], 'maxLength' => 3],
        ]));
    }

    public function testKeyNamesThatReferenceAnotherReferenceAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('propertyNames');
        (new SpecificationNormalizer())->fromJson(self::spec('3.1.0', [
            'Inner' => ['type' => 'string'],
            'Currency' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Inner']],
        ]));
    }
}
