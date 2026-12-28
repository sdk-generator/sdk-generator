<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use \PhpToken;

/** Format one declaration. Never substitute text inside literals or wire data. */
final class PhpFile
{
    private const string DOC_TYPE = '~\\\\\w+(?:\\\\\w+)*~';

    public static function render(string $namespace, string $class, string $body): string
    {
        $header = "<?php\ndeclare(strict_types=1);\n\nnamespace $namespace;\n\n";
        if (!str_contains($body, '\\')) {
            return $header . $body . "\n";
        }

        $tokens = PhpToken::tokenize('<?php ' . $body);
        $names = $groups = [];
        $taken = [strtolower($class) => true];
        foreach ($tokens as $token) {
            if ($token->id === T_NAME_FULLY_QUALIFIED) {
                $references = [$token->text];
            } elseif ($token->id === T_DOC_COMMENT) {
                preg_match_all(self::DOC_TYPE, $token->text, $matches);
                $references = $matches[0];
            } else {
                continue;
            }
            foreach ($references as $full) {
                $pos = (int) strrpos($full, '\\');
                $short = substr($full, $pos + 1);
                $names[$full] = $short;
                if (substr($full, 0, $pos) === '\\' . $namespace) {
                    $taken[strtolower($short)] = true;
                }
            }
        }

        foreach ($names as $full => $short) {
            $parent = substr($full, 0, -strlen($short) - 1);
            if ($parent === '\\' . $namespace) {
                continue;
            }
            $alias = $short;
            if (isset($taken[strtolower($alias)])) {
                $segments = explode('\\', trim($parent, '\\'));
                while ($segments && isset($taken[strtolower($alias)])) {
                    $alias = array_pop($segments) . $alias;
                }
                for ($n = 2; isset($taken[strtolower($alias)]); ++$n) {
                    $alias = $short . $n;
                }
            }
            $taken[strtolower($alias)] = true;
            $names[$full] = $alias;
            $groups[$parent][] = $alias === $short ? $short : "$short as $alias";
        }

        ksort($groups, SORT_STRING);
        $source = $header;
        foreach ($groups as $parent => $items) {
            $source .= self::statement($parent, $items);
        }
        if ($groups) {
            $source .= "\n";
        }
        foreach ($tokens as $token) {
            $source .= match ($token->id) {
                T_OPEN_TAG => '',
                T_NAME_FULLY_QUALIFIED => $names[$token->text],
                T_DOC_COMMENT => preg_replace_callback(
                    self::DOC_TYPE,
                    static fn (array $m) => $names[$m[0]],
                    $token->text,
                ),
                default => $token->text,
            };
        }
        return $source . "\n";
    }

    /** @param list<string> $items */
    private static function statement(string $parent, array $items): string
    {
        $prefix = "use $parent\\";
        if (count($items) === 1) {
            return $prefix . $items[0] . ";\n";
        }

        sort($items, SORT_STRING);
        if ($parent === '') {
            return $prefix . implode(";\n$prefix", $items) . ";\n";
        }
        $list = implode(', ', $items);
        $line = $prefix . '{' . $list . '};';
        return strlen($line) <= 120
            ? $line . "\n"
            : $prefix . "{\n    " . wordwrap($list, 116, "\n    ") . "\n};\n";
    }
}
