<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Generation\PhpApiNameResolver;
use SDKGenerator\Generator\Generation\PhpNameTransliterator;
use PHPUnit\Framework\TestCase;

final class SdkRootNameGenerationTest extends TestCase
{
    public function testNamespaceInferredFromTitleAndUnicodeNames(): void
    {
        self::assertSame('FacturasGuays', PhpApiNameResolver::fromTitle('Facturas Guays'));
        self::assertSame('CasafariApi', PhpApiNameResolver::fromTitle('Casafari API'));
        self::assertSame('StripeApi', PhpApiNameResolver::fromTitle('Stripe API'));
        self::assertSame('ExampleService', PhpApiNameResolver::fromTitle('Example Service'));
        self::assertSame('ExampleSdk', PhpApiNameResolver::fromTitle('Example SDK'));
        self::assertSame('CafeNino', PhpApiNameResolver::fromTitle('Café Niño'));
        self::assertSame('ZhongWen', PhpNameTransliterator::pascal('中文'));
    }

    public function testUnsupportedUnicodeDoesNotDisappear(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PhpApiNameResolver::fromTitle('🐱');
    }
}
