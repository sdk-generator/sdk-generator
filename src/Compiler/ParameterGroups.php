<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\{ApiContract, OperationDefinition, ParameterDefinition};

/** Reuse identical inputs across operations while keeping operation names for unique queries. */
final class ParameterGroups
{
    /** @var array<int, array<string, list<ParameterDefinition>>> */
    private array $groups = [];
    /** @var array<string, string> */
    private array $shared = [];

    public function __construct(ApiContract $contract)
    {
        $byName = $seen = [];
        foreach ($contract->operations as $operation) {
            $id = spl_object_id($operation);
            foreach ($operation->parameters as $parameter) {
                $this->groups[$id][$parameter->location][] = $parameter;
            }
            foreach ($this->groups[$id] ?? [] as $location => $parameters) {
                // An anonymous enum belongs to its route even if another operation has identical inputs.
                if (array_any($parameters, static fn ($p) => Types::hasInlineEnum($p->schema))) {
                    continue;
                }
                $key = self::key($parameters);
                if ($location !== 'query' || isset($seen[$key])) {
                    $stem = implode('', array_map(Names::type(...), array_column($parameters, 'wireName')));
                    $role = match ($location) {
                        'header' => 'Headers',
                        'cookie' => 'Cookies',
                        default => ucfirst($location),
                    };
                    $byName[Names::type($stem . $role)][$key] = true;
                }
                $seen[$key] = true;
            }
        }
        // Different constraints on the same fields need independent names.
        foreach ($byName as $name => $keys) {
            foreach ($keys as $key => $_) {
                $this->shared[$key] = $name . (count($keys) === 1 ? '' : substr($key, 0, 8));
            }
        }
    }

    /** @return array<string, list<ParameterDefinition>> */
    public function of(OperationDefinition $operation): array
    {
        return $this->groups[spl_object_id($operation)] ?? [];
    }

    /** @param list<ParameterDefinition> $parameters */
    public function sharedName(array $parameters): ?string
    {
        return $this->shared[self::key($parameters)] ?? null;
    }

    /** @param list<ParameterDefinition> $parameters */
    private static function key(array $parameters): string
    {
        return hash('xxh128', serialize($parameters));
    }
}
