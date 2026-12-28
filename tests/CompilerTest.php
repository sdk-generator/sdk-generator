<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\PackageWriter;
use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;

final class CompilerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/compiler-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public function testEachCompilationHasIsolatedTypesAndDependencies(): void
    {
        $contract = (new SpecificationNormalizer())->fromJson((string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi31.json'));
        $empty = new ApiContract('Empty', [], [], []);
        $compiler = new Compiler('Example\Accounts', 'example/accounts');
        $files = iterator_to_array($compiler->files($contract));
        self::assertArrayHasKey('src/DTOs/User.php', $files);
        self::assertStringContainsString('function getById(', $files['src/Api/UsersApi.php']);
        self::assertStringContainsString('Example\Accounts\AccountsSDK', $files['README.md']);
        $manifest = json_decode($files['composer.json'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['Example\\Accounts\\' => 'src/'], $manifest['autoload']['psr-4']);
        self::assertSame([
            'php' => '^8.4',
            'sdk-generator/sdk-client' => '^0.2.0',
            'sdk-generator/sdk-runtime' => '^5.0',
            'sdk-generator/typed-array' => '^2.0',
        ], $manifest['require']);
        self::assertCount(3, iterator_to_array($compiler->files($empty)));
        self::assertSame($files, iterator_to_array($compiler->files($contract)));
        $out = $this->root . '/accounts';
        self::assertSame(count($files), $compiler->write($contract, $out));
        foreach ($files as $path => $expected) {
            self::assertSame($expected, file_get_contents("$out/$path"));
        }
    }

    public function testRejectsUnsafePackageIdentity(): void
    {
        foreach ([['Bad;exit', 'ok/name'], ['PHP\\', 'ok/name'], ['OK', '../bad'], ['OK', 'sdk-generator/sdk-runtime']] as [$ns, $pkg]) {
            try {
                new Compiler($ns, $pkg);
                self::fail('Unsafe identity accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('Invalid', $error->getMessage());
            }
        }
    }

    public function testInvalidFileAfterValidFileLeavesNoPartialOutput(): void
    {
        foreach (['../escape.php', 'src/../escape.php', 'src\\Bad.php', 'src/client.php', 'src/Broken.php'] as $path) {
            try {
                PackageWriter::write("$this->root/out", [
                    'src/Client.php' => '<?php class Client {}',
                    'composer.json' => '{}',
                    $path => $path === 'src/Broken.php' ? '<?php class {' : '<?php',
                ], 'src/Client.php');
                self::fail("Bad output accepted: $path.");
            } catch (InvalidArgumentException|\RuntimeException $error) {
                self::assertStringContainsString($path, $error->getMessage());
            }
            self::assertSame(['.', '..'], scandir($this->root));
        }
    }

    public function testNeverOverwritesAnExistingDirectory(): void
    {
        file_put_contents("$this->root/keep", 'original');
        try {
            PackageWriter::write($this->root, [], 'src/Client.php');
            self::fail('Existing directory accepted.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('already exists', $error->getMessage());
        }
        self::assertSame('original', file_get_contents("$this->root/keep"));
    }
}
