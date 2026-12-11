<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Contract\OperationDefinition;
use InvalidArgumentException;

/**
 * The parameter classes of each operation: its path parameters (`PathParams`), and its query, header and cookie
 * parameters (`Params\Query`, `Headers`, `Params\Cookie`), each in its own class, following the route.
 */
final readonly class PhpOperationRequestEmitter
{
    public function __construct(
        private string $namespace,
        /** @var array<string,string> */
        private array $bodyTypes = [],
        private ParameterTypes $parameterTypes = new ParameterTypes(),
    ) {}

    /** The parameter without the limits of its schema (length, range, pattern): what operations that differ only in those share. */
    private static function withoutLimits(\SDKGenerator\Generator\Contract\ParameterDefinition $parameter): \SDKGenerator\Generator\Contract\ParameterDefinition
    {
        $s = $parameter->schema;
        return new \SDKGenerator\Generator\Contract\ParameterDefinition(
            $parameter->wireName, $parameter->location,
            new \SDKGenerator\Generator\Contract\SchemaDefinition(
                $s->kind, $s->nullable, $s->format, $s->reference, $s->items, $s->properties, $s->enumValues, $s->additionalProperties,
                [], $s->branches, null, $s->readOnly, $s->default, $s->hasDefault, $s->writeOnly, $s->title, $s->description, $s->discriminator, $s->annotations,
            ),
            $parameter->required, $parameter->serialization, $parameter->content, $parameter->annotations,
        );
    }

    /**
     * The parameter classes follow the URL tree, not operation IDs: the query of GET /v1/facturas/{id} is
     * Params\Query\V1\Facturas\ById\Get. A single scalar path parameter is a method argument; more make a PathParams class.
     *
     * @return array{files:array<string,string>,types:array<string,array{identifier:?array,payload:?array,bodyType:?string,separated:array<string,array{type:string,required:bool}>}>}
     */
    public function emitExecutable(ApiContract $contract): array
    {
        $files = [];
        $relaxedPaths = [];
        $types = [];
        $routes = PhpRouteNameResolver::resolve($contract);
        foreach ($contract->operations as $operation) {
            $pathParameters = array_values(array_filter($operation->parameters,
                static fn ($parameter): bool => $parameter->location === 'path'));
            $otherParameters = array_values(array_filter($operation->parameters,
                static fn ($parameter): bool => $parameter->location !== 'path'));

            $segments = $routes['parameterSegments'][$operation->operationId];
            $path = implode('/', $segments);
            $namespace = implode('\\', $segments);
            $identifier = null;
            if (count($pathParameters) === 1 && $pathParameters[0]->schema->kind !== \SDKGenerator\Generator\Contract\SchemaKind::Array
                && !isset($this->parameterTypes->objects[$operation->operationId]['path'][$pathParameters[0]->wireName])) {
                $parameter = $pathParameters[0];
                $resolved = PhpParameterTypeResolver::resolve(
                    $parameter->schema, $operation->operationId . '.' . $parameter->wireName, false, $contract->models,
                );
                $variable = PhpNameTransliterator::property($parameter->wireName);
                $identifier = [
                    'kind' => 'scalar',
                    'type' => $this->parameterTypes->enums[$operation->operationId]['path'][$parameter->wireName] ?? $resolved['type'],
                    'name' => $variable === 'payload' || $variable === 'params'
                        ? 'identifier' : $variable,
                    'wireName' => $parameter->wireName,
                ];
            } elseif ($pathParameters !== []) {
                $type = '\\' . $this->namespace . '\\PathParams\\' . $namespace;
                $filePath = "src/PathParams/$path.php";
                $source = $this->render(
                    $operation, end($segments), $this->namespace . '\\PathParams'
                        . (count($segments) > 1 ? '\\' . implode('\\', array_slice($segments, 0, -1)) : ''),
                    $contract, $pathParameters, 'PathParams',
                );
                if (isset($files[$filePath]) && $files[$filePath] !== $source) {
                    // Operations of one route share this class. Real contracts state the same identifier with different limits per
                    // operation (Stripe: `maxLength: 5000` on one verb, none on another): the class then keeps the shared definition
                    // without those limits, which never refuses a value an operation accepts. Any other difference is still a conflict.
                    $relaxed = array_map(self::withoutLimits(...), $pathParameters);
                    $relaxedSource = $this->render(
                        $operation, end($segments), $this->namespace . '\\PathParams'
                            . (count($segments) > 1 ? '\\' . implode('\\', array_slice($segments, 0, -1)) : ''),
                        $contract, $relaxed, 'PathParams',
                    );
                    $previous = isset($relaxedPaths[$filePath]) ? $relaxedPaths[$filePath]() : null;
                    if ($previous === null || $previous !== $relaxedSource) {
                        throw new InvalidArgumentException(
                            "Conflicting path parameter definitions for $filePath."
                        );
                    }
                    $source = $relaxedSource;
                }
                $relaxedPaths[$filePath] ??= fn (): string => $this->render(
                    $operation, end($segments), $this->namespace . '\\PathParams'
                        . (count($segments) > 1 ? '\\' . implode('\\', array_slice($segments, 0, -1)) : ''),
                    $contract, array_map(self::withoutLimits(...), $pathParameters), 'PathParams',
                );
                $files[$filePath] = $source;
                $identifier = ['kind' => 'dto', 'type' => $type,
                    'name' => 'identifier', 'wireName' => null];
            }

            if ($identifier !== null && in_array($identifier['name'], ['body', 'query', 'headers', 'cookies'], true)) {
                $identifier['name'] = 'identifier';
            }
            $separated = [];
            foreach (['query' => ['Params/Query', 'QueryParams'], 'header' => ['Headers', 'Headers'], 'cookie' => ['Params/Cookie', 'CookieParams']] as $location => [$folder, $base]) {
                $parameters = array_values(array_filter($otherParameters, static fn ($p): bool => $p->location === $location));
                if ($parameters === []) { continue; }
                $verb = ucfirst(strtolower($operation->method));
                $segmentsWithVerb = [...$segments, $verb];
                $type = '\\' . $this->namespace . '\\' . str_replace('/', '\\', $folder) . '\\' . implode('\\', $segmentsWithVerb);
                $file = "src/$folder/$path/$verb.php";
                $ns = $this->namespace . '\\' . str_replace('/', '\\', $folder) . '\\' . $namespace;
                if (isset($files[$file])) { throw new InvalidArgumentException("Duplicate operation parameters: $file"); }
                $files[$file] = $this->render($operation, $verb, $ns, $contract, $parameters, $base);
                $separated[$location] = ['type' => $type, 'required' => count(array_filter($parameters, static fn ($p): bool => $p->required)) > 0];
            }
            $payload = $operation->requestBody === null ? null : [
                'kind' => 'body', 'type' => $this->bodyTypes[$operation->operationId], 'required' => $operation->requestBody->required,
            ];
            $types[$operation->operationId] = [
                'identifier' => $identifier,
                'payload' => $payload,
                'bodyType' => $this->bodyTypes[$operation->operationId] ?? null,
                'separated' => $separated,
            ];
        }
        ksort($files, SORT_STRING);
        return ['files' => $files, 'types' => $types];
    }

    /** @param 'PathParams'|'QueryParams'|'Headers'|'CookieParams' $baseClass */
    private function render(OperationDefinition $operation, string $class, string $namespace, ApiContract $contract, array $parameters, string $baseClass): string
    {
        $arguments = [];
        $constructorDocs = [];
        $assignments = [];
        $formats = [];
        $content = [];
        $reserved = [];
        $fields = [];
        $runtimeValues = [];
        $usesWireAttributes = false;
        $required = [];
        $validation = [];
        $seen = [];
        $occupied = [];
        foreach ($parameters as $parameter) {
            if (isset($seen[$parameter->wireName])) {
                throw new InvalidArgumentException(
                    "Duplicate $parameter->location parameter $parameter->wireName at $operation->operationId",
                );
            }
            $seen[$parameter->wireName] = true;
            // Two wire names can give one PHP name (`X-Mode` and `x-mode`, `a.b` and `a-b`): the second takes a number.
            $field = PhpNameTransliterator::property($parameter->wireName);
            $index = 2;
            $candidate = $field;
            while (isset($occupied[strtolower($field)])) {
                $field = $candidate . $index++;
            }
            $occupied[strtolower($field)] = true;
            $parameterType = $this->parameterTypes->objects[$operation->operationId][$parameter->location][$parameter->wireName] ?? null;
            $resolved = $parameterType !== null
                ? ['type' => $parameterType, 'nullable' => \SDKGenerator\Generator\Parsing\QueryObjectSupport::nullable($parameter->schema, $contract->models), 'enumValues' => []]
                : PhpParameterTypeResolver::resolve(
                    $parameter->schema, $operation->operationId . '.' . $parameter->wireName, true, $contract->models,
                );
            $enumType = $this->parameterTypes->enums[$operation->operationId][$parameter->location][$parameter->wireName] ?? null;
            if ($enumType !== null) {
                $resolved['type'] = $enumType; // the enum already refuses any other value, so no rule repeats the list
                $resolved['enumValues'] = [];
            }
            if (in_array($baseClass, ['QueryParams', 'Headers', 'CookieParams'], true)) {
                if ($parameter->content !== []) {
                    $content[$parameter->wireName] = strtolower($parameter->content[0]->mediaType);
                } elseif ($parameterType !== null) {
                    $formats[$parameter->wireName] = \SDKGenerator\Generator\Parsing\QueryObjectSupport::format($parameter->serialization, $parameter->location, $parameter, $contract->models);
                } elseif ($resolved['type'] === 'array') {
                    $formats[$parameter->wireName] = \SDKGenerator\Generator\Parsing\QueryArraySupport::format($parameter->serialization, $parameter->location);
                }
                if ($baseClass === 'QueryParams' && $parameter->serialization->allowReserved === true) { $reserved[] = $parameter->wireName; }
            }
            $nullable = !$parameter->required || $resolved['nullable'];
            if (isset($resolved['phpDoc'])) {
                $fields[] = '    /** @var ' . $resolved['phpDoc'] . ($nullable ? '|null' : '') . ' */';
            }
            $fieldType = PhpParameterTypeResolver::nullableType($resolved['type'], $nullable);
            $wireAttribute = PhpContractEmitter::wireAttribute($parameter->wireName, $field);
            $usesWireAttributes = $usesWireAttributes || $wireAttribute !== '';
            $fields[] = $wireAttribute . '    public ' . $fieldType . ' $' . $field . ';';
            if ($parameterType === PhpContractEmitter::NATIVE_OBJECT && ($baseClass === 'PathParams' || $parameter->content !== [])) {
                $runtimeValues[$field] = 'Map';
            }
            $fieldIndex = array_key_last($fields);
            $argumentType = $fieldType;
            $default = '';
            if (!$parameter->required) {
                $argumentType = $fieldType === 'mixed' ? 'mixed' : (str_starts_with($fieldType, '?') ? substr($fieldType, 1) . '|null' : $fieldType) . '|\\SDKGenerator\\Runtime\\Omitted';
                $default = ' = \\SDKGenerator\\Runtime\\Omitted::Value';
            }
            if (PhpDoc::hasArray($argumentType)) {
                $docType = isset($resolved['phpDoc'])
                    ? $resolved['phpDoc'] . ($nullable ? '|null' : '') . ($parameter->required ? '' : '|\\SDKGenerator\\Runtime\\Omitted')
                    : PhpDoc::type($argumentType);
                $constructorDocs[] = '@param ' . $docType . ' $' . $field;
            }
            $arguments[$field] = ['required' => $parameter->required, 'code' => $argumentType . ' $' . $field . $default];
            $assignments[] = $parameter->required
                ? '        $this->' . $field . ' = $' . $field . ';'
                : '        if ($' . $field . ' !== \\SDKGenerator\\Runtime\\Omitted::Value) { $this->' . $field . ' = $' . $field . '; }';

            $rules = $resolved['validation'] ?? $parameter->schema->validation;
            if ($resolved['enumValues'] !== []) {
                $rules['enum'] = $resolved['enumValues'];
            }
            if ($rules !== []) {
                $validation[$field] = $rules;
                // A call only serializes, so the rules of a parameter are checked where the value is assigned: its `set` hook,
                // as in a model. (A native array cannot be edited in place once it has a hook, so lists have none.)
                if (!PhpDoc::hasArray($fieldType)) {
                    $fields[$fieldIndex] = preg_replace('/;\z/', " {\n        set {\n            \$this->assigning('$field', \$value);\n            \$this->$field = \$value;\n        }\n    }", $fields[$fieldIndex]);
                }
            }
            if ($parameter->required) {
                $required[] = $field;
            }
        }
        $source = "<?php\n"
            . "declare(strict_types=1);\n\n"
            . "namespace $namespace;\n\n"
            . "final class $class extends \\SDKGenerator\\Runtime\\$baseClass\n{\n"
            . ($required === [] ? '' : '    public const array REQUIRED_FIELDS = ' . PhpLiteral::export($required) . ";\n\n");
        if (in_array($baseClass, ['QueryParams', 'Headers', 'CookieParams'], true)) {
            if (!$usesWireAttributes) {
                $source .= "    protected const bool USES_WIRE_ATTRIBUTES = false;\n\n";
            }
            foreach (['SERIALIZATION' => $formats, 'CONTENT' => $content, 'ALLOW_RESERVED' => $reserved] as $constant => $value) {
                if ($value !== []) { $source .= "    protected const array $constant = " . PhpLiteral::export($value) . ";\n\n"; }
            }
        }
        if ($validation !== []) {
            $source .= '    protected const array VALIDATION = ' . PhpLiteral::export($validation) . ";\n\n";
        }
        $source .= implode("\n", $fields);
        if ($runtimeValues !== []) {
            // A native object parameter travels as a Map, which the parameter serializers know how to write.
            $source .= "\n\n    /** @return array<string, mixed> */\n"
                . "    public function initializedProperties(): array\n    {\n"
                . "        \$values = parent::initializedProperties();\n";
            foreach ($runtimeValues as $field => $runtimeClass) {
                $member = '$values[' . var_export($field, true) . ']';
                $source .= "        if (isset($member)) { $member = new \\SDKGenerator\\Runtime\\$runtimeClass($member); }\n";
            }
            $source .= "        return \$values;\n    }";
        }
        uasort($arguments, static fn (array $a, array $b): int => (int) $b['required'] <=> (int) $a['required']);
        $source .= "\n\n" . PhpDoc::render([], $constructorDocs) . "    public function __construct(" . implode(', ', array_column($arguments, 'code')) . ")\n    {\n"
            . implode("\n", $assignments) . "\n        \$this->validateLevel('request');\n    }";
        return $source . "\n}\n";
    }
}
