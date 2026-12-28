<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\{ApiContract, OperationDefinition, ParameterDefinition, RequestBodyDefinition, SchemaDefinition, SchemaKind};
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\{FormSupport, OAuthSchemeRules, RawMediaSupport};

/** Render only parameters that are present in the contract. */
final class OperationInputs
{
    /** @var array<string,string> */
    public private(set) array $dependencies = [];
    private bool $omitted = false;

    private readonly ParameterGroups $groups;

    public function __construct(private readonly Types $types, private readonly string $namespace, private readonly ApiContract $contract)
    {
        $this->groups = new ParameterGroups($contract);
    }

    /** @param array<string,string> $args
     *  @return list<string>
     */
    public function compile(OperationDefinition $op, string $hint, string $route, array &$args, string &$doc, string &$setup): array
    {
        $required = $optional = $bindings = [];
        $groups = $this->groups->of($op);

        foreach (['path' => 'path', 'query' => 'query', 'header' => 'headers', 'cookie' => 'cookies'] as $location => $key) {
            $parameters = $groups[$location] ?? [];
            if (!$parameters) {
                continue;
            }

            $first = $parameters[0];
            if ($location === 'path' && count($parameters) === 1 && $this->isSimple($first)) {
                $name = Names::field($first->wireName);
                if (in_array($name, ['query', 'headers', 'cookies', 'body', 'connector', 'server', 'contentType', 'onResponse'], true)) {
                    $name = 'path' . ucfirst($name);
                }
                $bindings[$first->wireName] = $name;
                $type = $this->types->type($first->schema, $hint . 'Id');
                $required[] = "$type \$$name";
                $wire = PhpLiteral::export($first->wireName);
                $args['path'] = "new \\SDKRuntime\\Request\\UriParams([$wire => \$$name])";
                continue;
            }

            $path = $location === 'path' ? $this->groups->path($op, $route) : $route;
            $type = $this->types->parameterGroup($location, $parameters, $path);
            if ($location === 'path') {
                foreach (Names::fields(array_column($parameters, 'wireName')) as $wire => $field) {
                    $bindings[$wire] = 'path->' . $field;
                }
            }

            if ($key === 'headers') {
                // A connector may supply required headers. Validate the merged values.
                $optional[] = "$type \$headers = new $type()";
            } elseif ($key === 'path' || array_any($parameters, static fn ($p) => $p->required)) {
                $required[] = "$type \$$key";
            } else {
                $optional[] = "?$type \$$key = null";
            }
            $args[$key] = '$' . $key;
        }

        if ($op->requestBody !== null) {
            $this->body($op->requestBody, $hint, $route, $args, $required, $optional, $doc, $setup);
        }

        if ($op->securityRequirements) {
            // A scope may reference a session identity instead of a path variable.
            $session = [];
            $requirements = $op->securityRequirements;
            foreach ($requirements as $index => $alternative) {
                foreach ($alternative as $name => $scopes) {
                    // Keep the credential mandatory. The server checks roles outside the OAuth scope protocol.
                    if ($scopes && array_any($this->contract->securitySchemes, static fn ($scheme) =>
                        $scheme->name === $name && OAuthSchemeRules::usesRoles($scheme->type))) {
                        $requirements[$index][$name] = [];
                        continue;
                    }
                    foreach ($scopes as $scope) {
                        preg_match_all('/\{([^{}]+)\}/', $scope, $matches);
                        foreach ($matches[1] as $placeholder) {
                            if (!isset($bindings[$placeholder])) {
                                $session[$placeholder] = $placeholder;
                            }
                        }
                    }
                }
            }
            foreach (Names::fields(array_values($session)) as $wire => $field) {
                $name = 'scope' . ucfirst($field);
                while (in_array($name, $bindings, true)) {
                    $name .= 'Value';
                }
                $required[] = "string \$$name";
                $bindings[$wire] = $name;
            }
            $args['requirements'] = PhpLiteral::export($requirements, 3, $bindings);
        } else {
            $args['auth'] = '[]';
        }
        return [...$required, ...$optional];
    }

    private function isSimple(ParameterDefinition $p): bool
    {
        $schema = $this->types->resolve($p->schema);
        return in_array($schema->kind, [SchemaKind::Integer, SchemaKind::String, SchemaKind::Number, SchemaKind::Boolean], true)
            && !$schema->enumValues && !$schema->validation && $schema->pattern === null && !$p->content
            && !in_array($p->serialization->style, ['matrix', 'label'], true);
    }

    /**
     * @param array<string,string> $args
     * @param list<string> $required
     * @param list<string> $optional
     */
    private function body(RequestBodyDefinition $body, string $hint, string $route, array &$args, array &$required, array &$optional, string &$doc, string &$setup): void
    {
        $schemas = [$body->mediaType => $body->schema];
        foreach ($body->content as $media) {
            if ($media->schema && !str_contains($media->mediaType, '*')) {
                $schemas[$media->mediaType] ??= $media->schema;
            }
        }

        $types = $checks = [];
        $formats = in_array($body->mediaType, [FormSupport::MEDIA, FormSupport::MULTIPART], true)
            ? FormSupport::formats($body, $this->contract->models) : null;
        foreach (Types::representations($schemas, $route) as $mime => [$schema, $path]) {
            $resolved = $this->types->resolve($schema);
            $types[$mime] = match (true) {
                $resolved->format === 'binary' => 'string|\\Psr\\Http\\Message\\StreamInterface',
                $schema == $body->schema && isset($types[$body->mediaType]) => $types[$body->mediaType],
                $mime === $body->mediaType && $formats => $this->types->form($schema, $hint . 'Body', $formats, $route),
                default => $this->types->type($schema, $hint . 'Body', $path),
            };
            if ($types[$mime] === '\stdClass' && ($rules = Types::objectRules($resolved))) {
                if (!$body->required && $mime === FormSupport::MEDIA && count($schemas) === 1
                    && $rules === ['additionalProperties' => false]) {
                    return;
                }
                $checks[$mime] = $rules;
            }
        }
        $media = PhpLiteral::export($body->mediaType);
        if (count($types) > 1) {
            $choice = $this->types->type(new SchemaDefinition(SchemaKind::String, enumValues: array_keys($types)), $hint . 'ContentType', $route . '\\ContentType');
            $optional[] = "?$choice \$contentType = null";
            $media = "\$contentType->value ?? $media";
        }

        $nullable = $this->types->nullable($body->schema);
        $parts = explode('|', implode('|', array_unique($types)));
        $value = '$body';
        if (FormSupport::preEncoded($body)) {
            $this->dependencies['guzzlehttp/psr7'] = '^2.13.8';
            $value = '\GuzzleHttp\Psr7\Utils::streamFor($body)';
        }
        if (array_any($parts, static fn (string $part) => str_contains($part, '\\Enums\\'))) {
            $value = count($parts) === 1
                ? ($body->required ? '$body->value' : '$body?->value')
                : '($body instanceof \BackedEnum ? $body->value : $body)';
        }
        $default = 'null';
        if ($nullable && RawMediaSupport::json($body->mediaType)) {
            $this->dependencies['guzzlehttp/psr7'] = '^2.13.8';
            $null = "\\GuzzleHttp\\Psr7\\Utils::streamFor('null')";
            $value = $parts === ['null'] ? $null : "\$body === null ? $null : $value";
            if (!$body->required) {
                $this->omitted = true;
                $parts[] = "\\{$this->namespace}\\Omitted";
                $default = end($parts) . '::Value';
                $value = "\$body === $default ? null : ($value)";
            }
        }
        if (($nullable || !$body->required) && !in_array('null', $parts, true)) {
            $parts[] = 'null';
        }
        if (in_array('mixed', $parts, true)) {
            // An open schema still needs a body supported by the runtime.
            $parts = array_merge(['array', 'string', 'int', 'float', 'bool', '\stdClass', '\SDKRuntime\Models\DTO', '\TypedArray\TypedArray'], array_diff($parts, ['mixed']));
        }
        $parts = array_unique($parts);
        if (in_array('array', $parts, true)) {
            $annotation = implode('|', array_map(static fn ($part) => $part === 'array' ? 'array<array-key, mixed>' : $part, $parts));
            $doc .= "     * @param $annotation \$body\n";
        }
        $type = implode('|', $parts);
        foreach ($checks as $mime => $rules) {
            $when = count($types) > 1 ? "($media) === " . PhpLiteral::export($mime) . ' && ' : '';
            if ($type !== '\stdClass') {
                $when .= '$body instanceof \stdClass && ';
            }
            foreach ($rules as $rule => $limit) {
                $check = match ($rule) {
                    'additionalProperties' => '(array) $body !== []',
                    'minProperties' => $limit === 1 ? '(array) $body === []' : 'count((array) $body) < ' . PhpLiteral::export($limit),
                    'maxProperties' => 'count((array) $body) > ' . PhpLiteral::export($limit),
                };
                $setup .= "        if ($when$check) {\n"
                    . "            throw new \\SDKRuntime\\Models\\ValidationException(self::class, 'body', '$rule');\n"
                    . "        }\n";
            }
        }
        if ($body->required) {
            $required[] = "$type \$body";
        } else {
            array_unshift($optional, "$type \$body = $default");
        }
        $args['body'] = $value;
        $args['contentType'] = $media;
    }

    /** @return iterable<string,string> */
    public function files(): iterable
    {
        if ($this->omitted) {
            yield 'src/Omitted.php' => "<?php\ndeclare(strict_types=1);\n\nnamespace $this->namespace;\n\nenum Omitted\n{\n    case Value;\n}\n";
        }
    }
}
