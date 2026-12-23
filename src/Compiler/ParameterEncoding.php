<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\{ParameterDefinition, SchemaKind};
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\{QueryArraySupport, QueryObjectSupport, RawMediaSupport};

/** Emit only the representation rules that differ from a runtime parameter's default. */
final class ParameterEncoding
{
    /** @param list<ParameterDefinition> $parameters */
    public static function method(string $location, array $parameters, Types $types): string
    {
        $writes = $query = $reserved = [];
        foreach ($parameters as $p) {
            $field = PhpLiteral::export($p->wireName);
            if ($p->content) {
                if (RawMediaSupport::json($p->content[0]->mediaType)) {
                    $writes[$field] = '$value = \SDKClient\Serializers\JsonSerializer::serialize(self::outgoing($value));';
                }
                continue;
            }

            $style = $p->serialization;
            $kind = $types->resolve($p->schema)->kind;
            $list = $kind === SchemaKind::Array;
            $object = $kind === SchemaKind::Object || $kind === SchemaKind::AllOf;
            if ($location === 'query') {
                $format = $list ? QueryArraySupport::format($style)
                    : ($object ? QueryObjectSupport::format($style, $location) : null);
                if (in_array($format, ['ssv', 'pipes', 'tsv', 'form-object', 'form-object-explode'], true)) {
                    $query[$field] = self::query($format);
                }
                if ($style->allowReserved) {
                    $reserved[] = $field;
                }
            } elseif ($location === 'header' && ($list || $object)) {
                $glue = self::separator(QueryArraySupport::format($style, $location));
                $writes[$field] = self::join($object, (bool) $style->explode, false, '', $glue);
            } elseif ($location === 'path' && ($object || $list || $style->style === 'label' || $style->style === 'matrix')) {
                $format = QueryArraySupport::format($style, $location);
                if ($list && $format === 'csv') {
                    continue;
                }
                $prefix = match ($style->style) {
                    'matrix' => $object && $style->explode ? ';' : ';' . rawurlencode($p->wireName) . '=',
                    'label' => '.',
                    default => '',
                };
                $glue = $prefix && $style->explode ? $prefix : rawurlencode(self::separator($format));
                $writes[$field] = self::join($object, (bool) $style->explode, true, $prefix, $glue === '%2C' ? ',' : $glue);
            }
        }

        $methods = [];
        if ($writes) {
            $cases = '';
            foreach ($writes as $name => $code) {
                $cases .= "            case $name:\n                $code\n";
                if (str_starts_with($code, '$value = ')) {
                    $cases .= "                break;\n";
                }
            }
            $methods[] = <<<PHP
                    /** @param array<array-key, mixed> \$data */
                    protected static function write(array &\$data, string \$field, mixed \$value): void
                    {
                        switch (\$field) {
                {$cases}        }
                        parent::write(\$data, \$field, \$value);
                    }
                PHP;
        }
        if ($query || $reserved) {
            $default = '\SDKClient\Serializers\FormSerializer::query([$name => $value], static::CSV)';
            $code = $default;
            if ($query) {
                $branches = '';
                foreach ($query as $name => $expr) {
                    $branches .= "                $name => $expr,\n";
                }
                $code = "match (\$name) {\n$branches                default => $default,\n            }";
            }
            $expand = '';
            if ($reserved) {
                $keys = implode(', ', $reserved);
                $expand = <<<PHP
                                if (in_array(\$name, [$keys], true)) {
                                    \$part = preg_replace_callback('/=([^&]*)/', static function (array \$m): string {
                                        if (preg_match('/%(?:23|5B|5D|26|2B|3D)/i', \$m[1])) {
                                            throw new \\UnexpectedValueException('Ambiguous reserved query value.');
                                        }
                                        return '=' . preg_replace('/%25([0-9a-f]{2})/i', '%$1', strtr(\$m[1], [
                                            '%3A' => ':', '%2F' => '/', '%3F' => '?', '%40' => '@', '%21' => '!', '%24' => '$',
                                            '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*', '%2C' => ',', '%3B' => ';',
                                        ]));
                                    }, \$part);
                                }

                    PHP;
            }
            $methods[] = <<<PHP
                    public function __toString(): string
                    {
                        \$parts = [];
                        foreach (\$this->toArray() as \$name => \$value) {
                            \$part = $code;
                {$expand}            if (\$part !== '') {
                                \$parts[] = \$part;
                            }
                        }
                        return implode('&', \$parts);
                    }
                PHP;
        }
        return implode("\n\n", $methods);
    }

    private static function separator(?string $format): string
    {
        return match ($format) {
            'ssv' => ' ', 'pipes' => '|', 'tsv' => "\t", default => ',',
        };
    }

    private static function query(string $format): string
    {
        if ($format === 'form-object-explode') {
            return '\SDKClient\Serializers\FormSerializer::query((array) $value)';
        }
        if ($format === 'form-object') {
            return '(array) $value === [] ? \'\' : rawurlencode((string) $name) . \'=\' . implode(\',\', array_map('
                . 'static fn ($k, $v) => rawurlencode((string) $k) . \',\' . rawurlencode(\SDKClient\Serializers\FormSerializer::text($v)), '
                . 'array_keys((array) $value), array_values((array) $value)))';
        }
        $separator = rawurlencode(self::separator($format));
        return "\$value === [] ? '' : rawurlencode((string) \$name) . '=' . str_replace(',', '$separator', \\SDKClient\\Serializers\\FormSerializer::csv(\$value) ?? '')";
    }

    private static function join(bool $object, bool $explode, bool $path, string $prefix, string $glue): string
    {
        $target = $path ? '$data["{{$field}}"]' : '$value';
        $item = '\SDKClient\Serializers\FormSerializer::text($item)';
        $key = '(string) $key';
        if ($path) {
            $item = "rawurlencode($item)";
            $key = "rawurlencode($key)";
        }
        $entry = $object ? $key . ($explode ? " . '=' . " : " . ',' . ") . $item : $item;
        $lead = $prefix === '' ? '' : PhpLiteral::export($prefix) . ' . ';
        $separator = PhpLiteral::export($glue);
        $finish = $path ? 'return;' : 'break;';
        return "\$parts = [];\n                foreach ((array) self::outgoing(\$value) as \$key => \$item) {\n"
            . "                    \$parts[] = $entry;\n                }\n"
            . "                $target = {$lead}implode($separator, \$parts);\n                $finish";
    }
}
