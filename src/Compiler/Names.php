<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\ModelDefinition;
use SDKGenerator\Generator\Generation\PhpNameTransliterator;
use SDKGenerator\Generator\Generation\PhpOperationNameResolver;

final class Names
{
    /** Only replace opaque qualifiers. Ordinary component keys remain authoritative. */
    public static function componentTitle(string $name, ?string $title): ?string
    {
        if (!preg_match(ModelDefinition::QUALIFIED, $name, $match)) {
            return null;
        }
        return preg_match('~__|[./]~', $match[1]) ? $match[1] : (trim($title ?? '') ?: $match[1]);
    }

    private static function componentName(string $name): string
    {
        return self::schema(self::componentTitle($name, null) ?? $name);
    }

    public static function componentPath(ModelDefinition $model, string $path, bool $shared, bool $needsRoute): ?string
    {
        $key = self::componentName($model->name);
        if ($shared && !$model->schema->enumValues) {
            return $path;
        }
        if ($key !== $path || str_contains($path, '\\')) {
            return $key;
        }
        $parent = $model->origin['parent'] ?? '';
        if ($parent !== '') {
            $owner = self::componentName($parent);
            return $owner . ($shared ? '' : '\\') . $key;
        }
        if ($shared || (!$needsRoute && !$model->schema->enumValues)) {
            return $path;
        }
        $resource = self::resource($model);
        return $resource === '' ? null : $resource . '\\' . $key;
    }

    private static function resource(ModelDefinition $model): string
    {
        // Ignore the operation and item placeholders. A collection and its items share an owner.
        $path = $model->origin['path'] ?? '';
        $route = self::route(explode('/{', $path, 2)[0]);
        $root = array_shift($route) ?? '';
        if ($root === 'Webhooks') {
            return $route[0] ?? $root;
        }
        array_pop($route);
        if (!$model->schema->enumValues) {
            foreach ($route as $part) {
                if (!preg_match('/^Resource\d+$/D', $part)) {
                    return $root . '\\' . $part;
                }
            }
        }
        return $root;
    }

    /** Distinct groups can share a title even on one route. Use their source, never their registration order. */
    public static function distinguish(ModelDefinition $model, string $path, bool $shared): string
    {
        $parent = $model->origin['parent'] ?? '';
        if ($shared && !$model->schema->enumValues) {
            return ($parent === '' ? self::resource($model) : self::componentName($parent)) . $path;
        }
        if ($model->schema->enumValues) {
            return self::resource($model) . '\\' . $path;
        }
        $key = self::componentName($model->name);
        if ($parent !== '') {
            return self::resource($model) . '\\' . $key;
        }
        $origin = $model->origin ?? throw new \InvalidArgumentException("No distinct source path for $path.");
        $route = self::route($origin['path']);
        $route[] = ucfirst(strtolower($origin['method']));
        $route[] = $key;
        return implode('\\', $route);
    }

    /** Keep the component hierarchy. A trailing number identifies a variant, not a namespace. */
    public static function schema(string $name): string
    {
        $parts = preg_split('~__|[./]~', $name, flags: PREG_SPLIT_NO_EMPTY) ?: [$name];
        if (count($parts) > 1 && ctype_digit(end($parts))) {
            $number = array_pop($parts);
            $parts[array_key_last($parts)] .= $number;
        }
        // Some merged contracts glue the source root to the provider (ProviderApiapi__schema).
        if (in_array(strtolower($parts[1] ?? ''), ['structures', 'schema', 'schemas'], true)) {
            $parts[0] = (string) preg_replace('/(?:api|src)$/D', '', $parts[0]);
        }
        $class = array_pop($parts);
        $path = [];
        foreach ($parts as $part) {
            if ($part !== '' && !in_array(strtolower($part), ['src', 'structures', 'schema', 'schemas'], true)) {
                $path[] = self::segment($part);
            }
        }
        $path[] = self::type($class);
        return implode('\\', $path);
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    public static function route(string $path, array &$keys = [], ?string &$lastKey = null): array
    {
        $lastKey = null;
        $keys = $route = [];
        foreach (explode('/', trim($path, '/')) as $part) {
            if ($part === '') {
                continue;
            }
            $part = (string) preg_replace('/\.(?:php\d*|aspx?|jsp|cgi)$/iD', '', $part);
            $route[] = self::segment($part, $lastKey);
            if ($lastKey !== null) {
                $keys[] = $lastKey;
            }
        }
        return $route;
    }

    public static function segment(string $part, ?string &$key = null): string
    {
        if (preg_match('/^\{([^{}]+)\}$/D', $part, $match)) {
            $key = self::type($match[1]);
            return 'By' . $key;
        }
        $key = null;
        return ctype_digit($part) ? 'Resource' . $part : self::type($part);
    }

    public static function type(string $raw): string
    {
        try {
            $name = PhpNameTransliterator::pascal($raw, 'schema name');
        } catch (\InvalidArgumentException) {
            return 'Value' . substr(hash('sha256', $raw), 0, 12);
        }
        if (PhpOperationNameResolver::isReserved($name)
            || preg_match('/^(?:iterable|con|prn|aux|nul|com\d|lpt\d)$/iD', $name)) {
            return $name . 'Model';
        }
        return $name;
    }

    public static function field(string $raw): string
    {
        try {
            return PhpNameTransliterator::property($raw);
        } catch (\InvalidArgumentException) {
            return 'field' . substr(hash('sha256', $raw), 0, 12);
        }
    }

    /**
     * Reserve literal identifiers first, so an alias cannot displace a real field.
     * @param list<string> $wires
     * @return array<array-key, string>
     */
    public static function fields(array $wires): array
    {
        $names = [];
        foreach ($wires as $wire) {
            if (isset($names[$wire])) {
                throw new \InvalidArgumentException("Duplicate field: $wire.");
            }
            $names[$wire] = self::field($wire);
            if ($names[$wire] === $wire) {
                $taken[$wire] = true;
            }
        }
        foreach ($names as $wire => $stem) {
            if ($stem !== (string) $wire) {
                $name = $stem;
                for ($i = 2; isset($taken[$name]); ++$i) {
                    $name = $stem . $i;
                }
                $names[$wire] = $name;
                $taken[$name] = true;
            }
        }
        return $names;
    }

    public static function method(string $raw): string
    {
        $name = PhpOperationNameResolver::resolve($raw);
        if (str_starts_with($name, '__')) {
            return 'operation' . $name;
        }
        return match (strtolower($name)) {
            'connect', 'connection', 'call' => $name . 'Operation',
            default => $name,
        };
    }
}
