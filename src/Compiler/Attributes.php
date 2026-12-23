<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\PropertyDefinition;
use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Generation\PhpLiteral;

/** Map native runtime rules first. Keep only residual JSON Schema checks on the final wire object. */
final class Attributes
{
    private const string PREFIX = '\\SDKRuntime\\Attributes\\';

    /** @var array<string, mixed> */
    private array $remaining;
    /** @var array<array-key, array<string,mixed>> */
    private array $properties = [];

    public function __construct(private readonly Types $types, Schema $schema)
    {
        $this->remaining = self::json($schema->validation);
    }

    public function field(PropertyDefinition $field, string $name): string
    {
        $value = $field->schema;
        $schema = $this->types->resolve($value);
        $attributes = [];
        if ($field->wireName !== $name) {
            $attributes[] = 'Wire(' . PhpLiteral::export($field->wireName) . ')';
        }
        if ($selector = $this->types->discriminator($schema)) {
            $attributes[] = substr($selector, strlen(self::PREFIX));
        }
        if ($value->readOnly || $schema->readOnly) {
            $attributes[] = 'ResponseOnly';
        } else {
            if ($value->writeOnly || $schema->writeOnly) {
                $attributes[] = 'RequestOnly';
            }
            if ($field->required) {
                $attributes[] = 'Required';
            }
            $validation = $schema->validation;
            if ($schema->kind === Kind::Boolean && is_bool(Types::fixedValue($schema))) {
                unset($validation['const'], $validation['jsonSchema']);
            }
            if ($schema->pattern !== null) {
                $attributes[] = 'Pattern(' . PhpLiteral::export($schema->pattern) . ')';
            }
            if (isset($validation['format'])) {
                $attributes[] = 'Format(' . PhpLiteral::export($validation['format']) . ')';
                unset($validation['format']);
            }
            foreach ([
                'Length' => ['minLength' => 'min', 'maxLength' => 'max'],
                'Range' => ['minimum' => 'min', 'maximum' => 'max', 'multipleOf' => 'multipleOf'],
                'Items' => ['minItems' => 'min', 'maxItems' => 'max'],
            ] as $attribute => $args) {
                $arguments = [];
                foreach ($args as $key => $parameter) {
                    if (isset($validation[$key])) {
                        $arguments[] = $parameter . ': ' . PhpLiteral::export($validation[$key]);
                        unset($validation[$key]);
                    }
                }
                if ($arguments) {
                    $attributes[] = $attribute . '(' . implode(', ', $arguments) . ')';
                }
            }
            if ($this->types->nullable($value) && ($field->required || $schema->validation || $schema->pattern !== null)) {
                $attributes[] = 'NullableField';
            }
            if ($schema->kind === Kind::Object) {
                $validation = Types::objectRules($schema) ?? [];
            }
            if ($rules = self::json($validation)) {
                if ($this->types->nullable($value)) {
                    $rules = ['anyOf' => [['type' => 'null'], $rules]];
                }
                $this->properties[$field->wireName] = $rules;
            }
        }
        return $attributes ? '    #[' . self::PREFIX . implode(', ' . self::PREFIX, $attributes) . "]\n" : '';
    }

    /** @param array<string,mixed> $rules
     * @return array<string,mixed>
     */
    private static function json(array $rules): array
    {
        unset($rules['schema']);
        if (is_string($rules['jsonSchema'] ?? null)) {
            $rules['allOf'] = [json_decode($rules['jsonSchema'], flags: JSON_THROW_ON_ERROR)];
            unset($rules['jsonSchema']);
        }
        return $rules;
    }

    public function record(): string
    {
        if ($this->properties) {
            $this->remaining['properties'] = (object) $this->properties;
        }
        if (!$this->remaining) {
            return '';
        }
        $json = json_encode($this->remaining, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return '#[' . self::PREFIX . 'Schema(' . PhpLiteral::export($json) . ")]\n";
    }
}
