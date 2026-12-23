<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKClient\Methods;
use SDKGenerator\Generator\Contract\{ApiContract, OperationDefinition};
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\ServerSupport;

/** Group operations by resource. Only one resource file is built at a time. */
final class Operations
{
    private readonly OperationInputs $inputs;
    private readonly OperationResponses $responses;

    public function __construct(
        private readonly ApiContract $contract,
        private readonly string $namespace,
        private readonly string $sdk,
        Types $types,
    ) {
        $this->inputs = new OperationInputs($types, $namespace, $contract);
        $this->responses = new OperationResponses($types);
    }

    /** @return array<string,string> */
    public function dependencies(): array
    {
        return $this->inputs->dependencies + $this->responses->dependencies;
    }

    /** @return iterable<string,string> */
    public function files(): iterable
    {
        yield "src/$this->sdk.php" => $this->base();
        $resources = [];
        foreach ($this->contract->operations as $operation) {
            [$resource, $method, $route] = self::route($operation);
            $key = strtolower($resource);
            $resources[$key]['name'] ??= $resource;
            $name = $method;
            if (isset($resources[$key]['methods'][strtolower($name)])) {
                $name = Names::method($operation->operationId);
            }
            $stem = $name;
            for ($n = 2; isset($resources[$key]['methods'][strtolower($name)]) || in_array(strtolower($name), ['call', 'connect', 'connection'], true); ++$n) {
                $name = $stem . $n;
            }
            $resources[$key]['methods'][strtolower($name)] = [$name, $operation, $route];
        }

        foreach ($resources as ['name' => $resource, 'methods' => $methods]) {
            $source = "final class $resource extends \\{$this->namespace}\\$this->sdk\n{\n";
            foreach ($methods as [$name, $operation, $route]) {
                try {
                    $source .= $this->method($operation, $name, $route) . "\n";
                } catch (\InvalidArgumentException $e) {
                    throw new \InvalidArgumentException("$operation->method $operation->path: " . $e->getMessage(), previous: $e);
                }
            }
            yield "src/Api/$resource.php" => PhpFile::render("{$this->namespace}\\Api", $resource, rtrim($source) . "\n}");
        }
        yield from $this->inputs->files();
    }

    /** @return array{string,string,string} */
    private static function route(OperationDefinition $operation): array
    {
        $resource = $keys = $route = [];
        foreach (explode('/', trim($operation->path, '/')) as $part) {
            if (preg_match('/^\{([^{}]+)\}$/D', $part, $match)) {
                $keys[] = $key = Names::type($match[1]);
                $route[] = 'By' . $key;
            } elseif ($part !== '') {
                $resource[] = $literal = (string) preg_replace('/\.(?:php\d*|aspx?|jsp|cgi)$/iD', '', $part);
                $route[] = ctype_digit($literal) ? 'Resource' . $literal : Names::type($literal);
            }
        }
        $class = Names::type($resource ? implode(' ', $resource) : 'Root') . 'Api';
        $verb = strtolower($operation->method);
        $method = $verb . ($keys ? 'By' . implode('And', $keys) : '');
        $route[] = ucfirst($verb);
        return [$class, $method, implode('\\', $route)];
    }

    private function base(): string
    {
        $servers = ServerSupport::specs($this->contract->serverDefinitions);
        $constants = $servers ? '    public const array SERVERS = ' . PhpLiteral::export($servers, 1) . ";\n\n" : '';
        return PhpFile::render($this->namespace, $this->sdk, <<<PHP
            abstract class $this->sdk
            {
                use \\SDKRuntime\\ApiClient;

            {$constants}    final protected static function connection(?\\SDKRuntime\\Connector \$connector, string|int|null \$server = null): \\SDKRuntime\\Connector
                {
                    \$connector ??= static::\$connector ?? throw new \\LogicException('Connect the SDK first.');
                    if (\$server !== null) {
                        \$connector = \$connector->server(\$server);
                    }
                    if (!\$connector->http_errors) {
                        throw new \\InvalidArgumentException('Use http_errors: true to receive typed HTTP errors.');
                    }
                    return \$connector;
                }
            }
            PHP);
    }

    private function method(OperationDefinition $operation, string $method, string $route): string
    {
        $hint = Names::type($operation->operationId);
        $verb = Methods::from($operation->method)->name;
        $uri = PhpLiteral::export($operation->path);
        $args = ['method' => "\\SDKClient\\Methods::$verb", 'uri' => $uri];
        $doc = $setup = '';
        $signature = $this->inputs->compile($operation, $hint, $route, $args, $doc, $setup);
        $type = $this->responses->compile($operation, $hint, $route, $args, $signature, $doc);
        if ($doc !== '') {
            $doc = "    /**\n" . $doc . "     */\n";
        }
        $signature[] = '?\SDKRuntime\Connector $connector = null';
        $server = '';
        if ($operation->serverSource !== 'root' && $operation->servers && $operation->servers !== $this->contract->servers) {
            $server = ', $server';
            $signature[] = 'string|int|null $server = ' . PhpLiteral::export($operation->servers[0]);
        } elseif (count($operation->servers) > 1) {
            $server = ', $server';
            $signature[] = 'string|int|null $server = null';
        }
        $args['connector'] = 'self::connection($connector' . $server . ')';
        if (isset($args['headers']) && $args['headers'] !== '$headers') {
            $setup .= '        $connector = ' . $args['connector'] . ";\n";
            $args['connector'] = '$connector';
        }
        $params = implode(",\n        ", $signature);
        $call = '';
        foreach ($args as $key => $value) {
            $call .= "            $key: $value,\n";
        }
        $return = $type === 'void' ? '' : 'return ';
        $end = '';
        // call() also describes clients that return error DTOs. This SDK always throws on HTTP errors.
        if ($return && $type !== 'mixed' && (isset($args['stream']) || str_contains($args['responses'], "'")
            || array_any($operation->responses, static fn ($r) => $r->status[0] >= '4'))) {
            $result = implode('|', array_map(static fn ($part) => match ($part) {
                '\Generator' => '\Generator<mixed, mixed>',
                'array' => 'array<array-key, mixed>',
                default => $part,
            }, explode('|', $type)));
            $setup .= "        /** @var $result \$result */\n";
            $return = '$result = ';
            $end = "        return \$result;\n";
        }
        $missing = in_array($type, ['void', 'mixed'], true) || in_array('null', explode('|', $type), true)
            ? '' : " ?? throw new \\UnexpectedValueException('Missing response body.')";
        return $doc . "    public static function $method(\n        $params,\n    ): $type {\n"
            . "{$setup}        {$return}self::call(\n$call        )$missing;\n{$end}    }\n";
    }
}
