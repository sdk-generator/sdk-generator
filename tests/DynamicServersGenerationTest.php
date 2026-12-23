<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\ServerSupport;
use PHPUnit\Framework\TestCase;

/** Selectable and templated servers reach the runtime, so one SDK serves regions and environments. */
final class DynamicServersGenerationTest extends TestCase
{
    private static int $loaded = 0;

    private const TEMPLATED = [
        ['url' => 'https://{region}.api.example.test/{version}', 'variables' => [
            'region' => ['default' => 'eu', 'enum' => ['eu', 'us']],
            'version' => ['default' => 'v1'],
        ]],
        ['url' => 'https://sandbox.example.test/v1'],
    ];

    public function testSpecsKeepTemplatesDefaultsAndEnums(): void
    {
        self::assertSame([
            ['url' => 'https://{region}.api.example.test/{version}', 'variables' => [
                'region' => ['default' => 'eu', 'enum' => ['eu', 'us']],
                'version' => ['default' => 'v1'],
            ]],
            ['url' => 'https://sandbox.example.test/v1'],
        ], ServerSupport::specs(self::TEMPLATED));
        self::assertTrue(ServerSupport::isDynamic(self::TEMPLATED));
        self::assertTrue(ServerSupport::isDynamic([['url' => 'https://a/{x}', 'variables' => ['x' => ['default' => 'y']]]]));
        self::assertFalse(ServerSupport::isDynamic([['url' => 'https://a.example.test']]));
        self::assertFalse(ServerSupport::isDynamic([]));
    }
}
