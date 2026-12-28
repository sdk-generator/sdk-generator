<?php
declare(strict_types=1);
namespace SDKGenerator\Generator\Parsing;

use SDKGenerator\Generator\Contract\ModelDefinition;
use SDKGenerator\Generator\Contract\SchemaDefinition;
use SDKGenerator\Generator\Contract\SchemaKind;
use SDKGenerator\Generator\Diagnostics\JsonPointer;

/** Shared alias lookup; recursive object models stop at their object schema. */
final class SchemaReferences {
    /** @param list<ModelDefinition> $models */
    public static function resolve(SchemaDefinition $schema, array $models): SchemaDefinition {
        return self::target($schema, $models)[0];
    }
    /** @param list<ModelDefinition> $models */
    public static function name(SchemaDefinition $schema, array $models): ?string {
        return self::target($schema, $models)[1];
    }
    /** @param list<ModelDefinition> $models
     * @return array{SchemaDefinition,?string}
     */
    private static function target(SchemaDefinition $schema, array $models): array {
        $seen = []; $name = null;
        while ($schema->kind === SchemaKind::Reference) {
            if (count($seen) >= 128) { throw new \InvalidArgumentException('Schema alias depth exceeds 128.'); }
            $name = $schema->reference;
            if ($name === null || isset($seen[$name])) { throw new \InvalidArgumentException('Cyclic or invalid schema alias.'); }
            $seen[$name] = true; $resolved = null;
            foreach ($models as $model) { if ($model->name === $name) { $resolved = $model->schema; break; } }
            if ($resolved === null) { throw new \InvalidArgumentException("Unknown schema alias $name."); }
            $schema = $resolved;
        }
        return [$schema, $name];
    }

    /** Decode the existing JSON Pointer implementation, retaining the model ID verbatim. */
    public static function localName(string $reference, string $dialect): string {
        $tokens = JsonPointer::tokens($reference);
        $prefix = $dialect === 'swagger2' ? ['definitions'] : ['components', 'schemas'];
        if (count($tokens) !== count($prefix) + 1 || array_slice($tokens, 0, -1) !== $prefix || end($tokens) === '') {
            throw new \InvalidArgumentException('Expected a local schema component reference.');
        }
        return $tokens[count($prefix)];
    }

    /**
     * A bundled component can have a digest instead of a source namespace.
     * Prefer the declaring schema over the first operation that reaches it.
     * A route is only needed when the declarations cannot distinguish two names.
     * @param list<string> $methods
     * @return array<string,array{path:string,method:string,parent:string}>
     */
    public static function origins(array $document, array $definitions, array $methods): array
    {
        $origins = $children = $parents = $unique = $titles = [];
        foreach ($definitions as $parent => $schema) {
            if (!is_array($schema)) {
                continue;
            }
            $key = preg_match(ModelDefinition::QUALIFIED, (string) $parent, $match) ? $match[1] : (string) $parent;
            $titles[$parent] = $key;
            $unique[$key] = !isset($unique[$key]);
            foreach (self::references($schema) as $reference) {
                $children[$parent][] = $reference;
                if ($reference !== $parent && is_array($definitions[$reference] ?? null)) {
                    $parents[$reference][] = (string) $parent;
                }
            }
        }
        foreach (['webhooks', 'paths'] as $section) {
            $paths = $document[$section] ?? [];
            if (!is_array($paths)) {
                continue;
            }
            ksort($paths);
            foreach ($paths as $path => $operations) {
                if (!is_array($operations)) {
                    continue;
                }
                $route = $section === 'paths' ? (string) $path : '/webhooks/' . $path;
                foreach ($methods as $method) {
                    if (!is_array($operations[$method] ?? null)) {
                        continue;
                    }
                    $pending = [
                        self::references($operations[$method]),
                        self::references($operations['parameters'] ?? []),
                    ];
                    while ($pending) {
                        foreach (array_pop($pending) as $name) {
                            if (!isset($origins[$name]) && isset($definitions[$name])) {
                                $origins[$name] = ['path' => $route, 'method' => $method, 'parent' => ''];
                                $pending[] = $children[$name] ?? [];
                            }
                        }
                    }
                }
            }
        }
        foreach ($parents as $name => $candidates) {
            $parent = end($candidates);
            // Enums use the immediate parent. For records, find the nearest unambiguous owner.
            if (!isset($definitions[$name]['enum']) && !$unique[$titles[$name]]) {
                $seen = [$name => true];
                for ($i = 0; isset($candidates[$i]); ++$i) {
                    $candidate = $candidates[$i];
                    if (isset($seen[$candidate])) {
                        continue;
                    }
                    $seen[$candidate] = true;
                    if ($unique[$titles[$candidate]]) {
                        $parent = $candidate;
                        break;
                    }
                    if (isset($parents[$candidate])) {
                        array_push($candidates, ...$parents[$candidate]);
                    } else {
                        $parent = $candidate;
                    }
                }
            }
            $origins[$name] = ['parent' => $parent] + ($origins[$name] ?? ['path' => '', 'method' => '']);
        }
        return $origins;
    }

    /** @return iterable<string> */
    private static function references(array $node): iterable
    {
        foreach ($node as $key => $value) {
            if ($key === '$ref' || ($key === 'discriminator' && is_array($value['mapping'] ?? null))) {
                foreach ($key === '$ref' ? [$value] : $value['mapping'] as $reference) {
                    if (is_string($reference) && preg_match('~^#/(?:components/schemas|definitions)/~', $reference)) {
                        $parts = JsonPointer::tokens($reference);
                        yield (string) end($parts);
                    }
                }
            } elseif (is_array($value) && !in_array($key, ['example', 'examples', 'default'], true)) {
                yield from self::references($value);
            }
        }
    }

    public static function raw(array $schema, array $document): array {
        $seen = [];
        while (isset($schema['$ref'])) {
            if (count($seen) >= 128) { throw new \InvalidArgumentException('Raw schema alias depth exceeds 128.'); }
            $reference = $schema['$ref'];
            if (!is_string($reference) || isset($seen[$reference])) { throw new \InvalidArgumentException('Cyclic or invalid raw schema alias.'); }
            $seen[$reference] = true; $schema = JsonPointer::resolve($document, $reference);
            if (!is_array($schema)) { throw new \InvalidArgumentException('Expected an object schema alias.'); }
        }
        return $schema;
    }
}
