<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests\Support;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SDKClient\Transport\Transport;
use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Contract\ApiContract;

final class FixtureClient implements Transport
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $replies;

    public function __construct(ResponseInterface ...$replies)
    {
        $this->replies = array_values($replies);
    }

    public function send(RequestInterface $request, bool $stream = false): ResponseInterface
    {
        $this->requests[] = $request;
        return array_shift($this->replies) ?? throw new RuntimeException("Unexpected request to {$request->getUri()}");
    }

    /** Compile trusted test fixtures under a unique namespace and load the complete package.
     * @return array<string,string>
     */
    public static function load(ApiContract $contract, string $namespace, string $package = 'example/fixture'): array
    {
        $files = iterator_to_array((new Compiler($namespace, $package))->files($contract));
        self::loadFiles($namespace, $files);
        return $files;
    }

    /** @param array<string,string> $files */
    public static function loadFiles(string $namespace, array $files): void
    {
        $classes = [];
        foreach ($files as $path => $source) {
            if (str_starts_with($path, 'src/') && str_ends_with($path, '.php')) {
                $classes[$namespace . '\\' . str_replace('/', '\\', substr($path, 4, -4))] = $source;
            }
        }

        $load = static function (string $class) use ($classes): void {
            if (isset($classes[$class])) {
                eval(substr($classes[$class], 5));
            }
        };
        spl_autoload_register($load);
        try {
            foreach (array_keys($classes) as $class) {
                if (!class_exists($class)) {
                    throw new RuntimeException("Missing generated class $class.");
                }
            }
        } finally {
            spl_autoload_unregister($load);
        }
    }
}
