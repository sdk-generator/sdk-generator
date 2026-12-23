<?php
declare(strict_types=1);

namespace SDKGenerator\Generator;

use Generator;
use InvalidArgumentException;
use SDKGenerator\Generator\Compiler\{Names, Operations, PackageWriter, Types};
use SDKGenerator\Generator\Contract\ApiContract;

/** Compile one normalized contract. A new compilation owns all its names and state. */
final readonly class Compiler
{
    private string $sdk;

    public function __construct(private string $namespace, private string $packageName)
    {
        if (!preg_match('/^[a-zA-Z_]\w*(?:\\\\[a-zA-Z_]\w*)*$/D', $namespace)) {
            throw new InvalidArgumentException("Invalid PHP namespace: $namespace.");
        }
        if (!preg_match('{^[a-z0-9]+(?:[._-][a-z0-9]+)*/[a-z0-9]+(?:[._-][a-z0-9]+)*$}D', $packageName)
            || in_array($packageName, ['sdk-generator/sdk-runtime', 'sdk-generator/sdk-client', 'sdk-generator/typed-array', 'sdk-generator/sdk-generator'], true)) {
            throw new InvalidArgumentException("Invalid or conflicting Composer package: $packageName.");
        }

        $parts = explode('\\', $namespace);
        $name = Names::type(end($parts));
        $this->sdk = preg_replace('/SDK$/iD', '', $name) . 'SDK';
    }

    /** @return Generator<string,string> Paths relative to the package root. */
    public function files(ApiContract $contract): Generator
    {
        $types = new Types($contract, $this->namespace);
        $operations = new Operations($contract, $this->namespace, $this->sdk, $types);
        yield from $operations->files();
        yield from $types->files();
        yield 'composer.json' => json_encode([
            'name' => $this->packageName,
            'description' => 'PHP SDK for ' . $contract->title,
            'type' => 'library',
            'license' => 'MIT',
            'require' => [
                'php' => '^8.4',
                'sdk-generator/sdk-client' => '^0.2.0',
                'sdk-generator/sdk-runtime' => '^4.0',
                'sdk-generator/typed-array' => '^2.0',
            ] + $operations->dependencies(),
            'autoload' => ['psr-4' => [$this->namespace . '\\' => 'src/']],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        yield 'README.md' => $this->readme($contract);
    }

    public function write(ApiContract $contract, string $directory): int
    {
        return PackageWriter::write($directory, $this->files($contract), "src/$this->sdk.php");
    }

    private function readme(ApiContract $contract): string
    {
        $server = $contract->servers[0] ?? '';
        $url = preg_match('~^https?://[^@?#{}\s]+$~iD', $server) ? $server : 'https://api.example.com';
        $base = var_export($url, true);
        $auth = $contract->securitySchemes
            ? "\nConfigure SDK Client Security on the connector with these scheme names: "
                . implode(', ', array_map(static fn ($scheme) => '`' . str_replace('`', '', $scheme->name) . '`', $contract->securitySchemes)) . ". Supply session scope values from your application.\n"
            : '';
        return <<<MD
            # {$this->packageName}

            Install the dependencies with `composer install` in this directory. Use PHP 8.4+ with cURL.

            ```php
            use {$this->namespace}\\{$this->sdk};
            use SDKRuntime\\Connector;

            require __DIR__ . '/vendor/autoload.php';

            {$this->sdk}::connect(new Connector($base, http_errors: true));
            ```

            Check the URL before connecting. The [resource classes](src/Api) expose static methods with typed inputs. A `connector:` argument overrides the connection for one operation. Each connector must enable HTTP errors. Catch `SDKRuntime\\ApiException` to read the response and its decoded `error`.
            $auth
            [Runtime guide](https://github.com/sdk-generator/sdk-runtime/tree/v4.0.0/docs)

            MD;
    }
}
