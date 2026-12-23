<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Names;
use SDKGenerator\Generator\Compiler\Source;

final class CompilerSourceTest extends TestCase
{
    public static function fixtures(): iterable
    {
        foreach (['accounts-openapi30.json', 'accounts-openapi31.json', 'accounts-swagger2.json',
            'library-postman21.json', 'insomnia-v5.yaml', 'library.har', 'library-raml08.raml', 'multifile-accounts/api.json'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('fixtures')]
    public function testEachReaderBuildsTheSameKindOfContract(string $name): void
    {
        $source = new Source();
        $contract = $source->read(__DIR__ . '/fixtures/' . $name, resolveLocal: str_contains($name, '/'));
        self::assertNotEmpty($contract->operations);
        $compiler = new Compiler('Example\\Api', 'example/api');
        $count = 0;
        foreach ($compiler->files($contract) as $path => $data) {
            if (str_ends_with($path, '.php')) {
                \PhpToken::tokenize($data, TOKEN_PARSE);
            }
            if (str_starts_with($path, 'src/Api/')) {
                $count += substr_count($data, 'public static function ');
            }
        }
        self::assertSame(count($contract->operations), $count);
    }

    public function testNamesCannotHideBaseClientMethodsOrCollideWithDevices(): void
    {
        self::assertSame('connectOperation', Names::method('connect'));
        self::assertSame('operation__construct', Names::method('__construct'));
        self::assertSame('NULModel', Names::type('NUL'));
        self::assertSame('ClassModel', Names::type('class'));
        self::assertSame('Direccion', Names::type('dirección'));
        self::assertNotSame(Names::field('-'), Names::field('+'));
        self::assertNotSame(Names::type(''), Names::type('+'));
    }

    public function testIncompatibleFlagsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Source())->read(__DIR__ . '/fixtures/accounts-openapi31.json', strict: true, repair: true);
    }
}
