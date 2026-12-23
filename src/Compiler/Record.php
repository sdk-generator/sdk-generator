<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Generation\PhpLiteral;

/** DTOs and parameter groups are plain public properties. The runtime owns their behavior. */
final readonly class Record
{
    public function __construct(private Types $types) {}

    /**
     * @param list<string> $csv
     * @param true|list<array-key> $indexed
     */
    public function emit(
        string $class,
        Schema $schema,
        string $folder,
        array $csv,
        true|array $indexed,
        string $write,
        string $flat,
        string $path,
    ): string {
        $base = match ($folder) {
            'DTOs' => '\SDKRuntime\Models\DTO',
            'Path' => '\SDKRuntime\Request\UriParams',
            'Query' => '\SDKRuntime\Request\QueryParams',
            'Headers' => '\SDKRuntime\Request\Headers',
            'Cookies' => '\SDKRuntime\Request\Cookies',
            default => throw new \InvalidArgumentException("Unknown record group: $folder."),
        };
        $members = [];
        if ($csv) {
            $members[] = '    protected const array CSV = ' . PhpLiteral::export($csv, 1) . ';';
        }
        $names = Names::fields(array_column($schema->properties, 'wireName'));
        $attributes = new Attributes($this->types, $schema);
        $constants = [];
        foreach ($schema->properties as $field) {
            $name = $names[$field->wireName];
            $literal = $this->types->fixedField($field, $asConstant);
            if ($folder === 'DTOs' && $asConstant) {
                $constant = strtoupper($name);
                while (isset($constants[$constant]) || in_array($constant, ['CLASS', 'OMIT_NULL', 'SCALARS'], true)) {
                    $constant = 'FIELD_' . $constant;
                }
                $constants[$constant] = true;
                $wire = PhpLiteral::export($field->wireName);
                $type = get_debug_type($literal);
                $members[] = "    #[\SDKRuntime\Attributes\Wire($wire)]\n    public const $type $constant = " . PhpLiteral::export($literal) . ';';
                continue;
            }
            $useIndex = $indexed === true || in_array($field->wireName, $indexed, true);
            $type = $this->types->property($field->schema, ucfirst($name), $useIndex, $flat, $path);
            $prefix = $attributes->field($field, $name);
            $members[] = Types::arrayDoc($type) . $prefix . "    public $type \$$name;";
        }

        $extra = $schema->additionalProperties;
        if ($folder === 'DTOs' && ($extra === true || $extra instanceof Schema)) {
            $name = 'additionalProperties';
            while (in_array($name, $names, true)) {
                $name .= '_';
            }
            $type = $this->types->extraMap($schema, $flat . 'AdditionalProperties', $path . '\\AdditionalProperties');
            $members[] = "    #[\SDKRuntime\Attributes\AdditionalProperties]\n    public $type \$$name;";
        }
        if ($write !== '') {
            $members[] = $write;
        }
        $prefix = $folder === 'DTOs' ? $attributes->record() : '';
        return "{$prefix}final class $class extends $base\n{\n" . implode("\n\n", $members) . "\n}";
    }
}
