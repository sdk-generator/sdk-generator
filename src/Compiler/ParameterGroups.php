<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\{ApiContract, OperationDefinition, ParameterDefinition};

/** Group inputs by location. Only identical identifiers on the same route can share a class. */
final class ParameterGroups
{
    /** @var array<int, array<string, list<ParameterDefinition>>> */
    private array $groups = [];
    /** @var array<string, true> */
    private array $perMethod = [];

    public function __construct(ApiContract $contract)
    {
        $paths = [];
        foreach ($contract->operations as $operation) {
            $id = spl_object_id($operation);
            $path = [];
            foreach ($operation->parameters as $parameter) {
                $this->groups[$id][$parameter->location][] = $parameter;
                if ($parameter->location === 'path') {
                    // Descriptions and examples do not change the identifier.
                    $schema = (array) $parameter->schema;
                    unset($schema['description'], $schema['annotations']);
                    $path[$parameter->wireName] = serialize([$schema, $parameter->serialization, $parameter->content]);
                }
            }
            if ($path && ($paths[$operation->path] ??= $path) !== $path) {
                $this->perMethod[$operation->path] = true;
            }
        }
    }

    /** @return array<string, list<ParameterDefinition>> */
    public function of(OperationDefinition $operation): array
    {
        return $this->groups[spl_object_id($operation)] ?? [];
    }

    public function path(OperationDefinition $operation, string $route): string
    {
        return isset($this->perMethod[$operation->path]) ? $route : substr($route, 0, (int) strrpos($route, '\\'));
    }
}
