<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Generation\PhpNameTransliterator;
use SDKGenerator\Generator\Generation\PhpOperationNameResolver;

final class Names
{
    /** Only replace opaque qualifiers. Ordinary component keys remain authoritative. */
    public static function componentTitle(string $name, ?string $title): ?string
    {
        if (!preg_match('/^[a-f0-9]{64}\.(.+)$/iD', $name, $match)) {
            return null;
        }
        return trim($title ?? '') ?: $match[1];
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
                $path[] = self::type($part);
            }
        }
        $path[] = self::type($class);
        return implode('\\', $path);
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
        return strlen($name) > 112 ? substr($name, 0, 96) . substr(hash('sha256', $name), 0, 16) : $name;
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
