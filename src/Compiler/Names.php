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

    public static function componentPath(ModelDefinition $model, string $path): string
    {
        $key = self::componentTitle($model->name, null) ?? $model->name;
        if (str_contains($path, '\\') || $model->origin === null) {
            return self::schema($key);
        }
        $route = self::route($model->origin['path']);
        $route[] = ucfirst(strtolower($model->origin['method']));
        $route[] = self::type($key);
        return implode('\\', $route);
    }

    /** Distinct groups can share a title even on one route. Use their source, never their registration order. */
    public static function distinguish(ModelDefinition $model, string $path, bool $shared): string
    {
        if ($shared) {
            $key = self::componentTitle($model->name, null) ?? $model->name;
            return (self::route($model->origin['path'] ?? '')[0] ?? '') . self::schema($key);
        }
        $parent = $model->origin['parent'] ?? '';
        if ($parent === '') {
            throw new \InvalidArgumentException("No distinct source path for $path.");
        }
        $parts = explode('\\', $path);
        $class = array_pop($parts);
        $parts[] = self::schema(self::componentTitle($parent, null) ?? $parent);
        return implode('\\', $parts) . '\\' . $class;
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
