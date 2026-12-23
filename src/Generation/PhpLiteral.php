<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

use InvalidArgumentException;

/** Emits canonical modern PHP array literals, never legacy array(...). */
final class PhpLiteral
{
    /** @param array<array-key,string> $bindings Wire placeholders to generated argument or parameter property names. */
    public static function export(mixed $value, int $level = 0, array $bindings = []): string
    {
        if ($bindings && is_string($value) && str_contains($value, '{')) {
            return self::expression($value, $bindings);
        }
        if (!is_array($value)) {
            if (!is_null($value) && !is_bool($value) && !is_int($value)
                && !is_float($value) && !is_string($value)) {
                throw new InvalidArgumentException('Unsupported value in generated PHP literal.');
            }
            return var_export($value, true);
        }
        if ($value === []) {
            return '[]';
        }
        $rows = [];
        $prefix = str_repeat('    ', $level + 1);
        $list = array_is_list($value);
        foreach ($value as $key => $item) {
            $label = $list ? '' : self::export($key) . ' => ';
            $rows[] = $prefix . $label . self::export($item, $level + 1, $bindings) . ',';
        }
        return "[\n" . implode("\n", $rows) . "\n" . str_repeat('    ', $level) . ']';
    }

    /** @param array<array-key,string> $bindings */
    private static function expression(string $value, array $bindings): string
    {
        $parts = preg_split('/(\{[^{}]+\})/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $source = [];
        foreach ($parts as $index => $part) {
            if ($part === '') {
                continue;
            }
            $name = $index % 2 ? $bindings[substr($part, 1, -1)] ?? null : null;
            if ($name === null) {
                $source[] = var_export($part, true);
            } elseif (preg_match('/^[a-zA-Z_]\w*(?:->[a-zA-Z_]\w*)?$/D', $name)) {
                $source[] = '$' . $name;
            } else {
                throw new InvalidArgumentException("Invalid PHP argument for $part.");
            }
        }
        return count($source) === 1 ? '(string) ' . $source[0] : implode(' . ', $source);
    }
}
