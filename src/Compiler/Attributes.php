<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\PropertyDefinition;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Generation\PhpLiteral;

final readonly class Attributes
{
    private const string PREFIX = '\\SDKRuntime\\Attributes\\';

    public function __construct(private Types $types) {}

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
            $beforeChecks = count($attributes);
            $validation = $schema->validation;
            if ($schema->pattern !== null) {
                $attributes[] = 'Pattern(' . PhpLiteral::export($schema->pattern) . ')';
            }
            if (isset($validation['format'])) {
                $attributes[] = 'Format(' . PhpLiteral::export($validation['format']) . ')';
            }
            // Range ignores strings, so the numeric branch can keep its own bounds.
            if (count($schema->branches) === 2 && in_array($schema->kind, [Kind::OneOf, Kind::AnyOf], true)) {
                [$first, $second] = $schema->branches;
                if ($first->kind === Kind::String && $second->kind === Kind::Number
                    || $first->kind === Kind::Number && $second->kind === Kind::String) {
                    $schema = $first->kind === Kind::Number ? $first : $second;
                    $validation = $schema->validation;
                }
            }
            if ($schema->kind === Kind::Integer) {
                if (isset($validation['exclusiveMinimum'])) {
                    /** @var int|float $min */
                    $min = $validation['exclusiveMinimum'];
                    $validation['minimum'] = max($validation['minimum'] ?? PHP_INT_MIN, (is_int($min) ? $min : floor($min)) + 1);
                }
                if (isset($validation['exclusiveMaximum'])) {
                    /** @var int|float $max */
                    $max = $validation['exclusiveMaximum'];
                    $validation['maximum'] = min($validation['maximum'] ?? PHP_INT_MAX, (is_int($max) ? $max : ceil($max)) - 1);
                }
            }
            if ($schema->kind === Kind::Object && !$schema->properties && $schema->additionalProperties === false) {
                $validation['maxProperties'] = 0;
            }
            $bounds = match ($schema->kind) {
                Kind::Array => ['minItems' => 'min', 'maxItems' => 'max'],
                Kind::String => ['minLength' => 'min', 'maxLength' => 'max'],
                Kind::Object => $schema->properties ? [] : ['minProperties' => 'min', 'maxProperties' => 'max'],
                Kind::Integer, Kind::Number => ['minimum' => 'min', 'maximum' => 'max', 'multipleOf' => 'multipleOf'],
                default => [],
            };
            $arguments = [];
            foreach ($bounds as $key => $parameter) {
                if (isset($validation[$key])) {
                    $arguments[] = $parameter . ': ' . PhpLiteral::export($validation[$key]);
                }
            }
            if ($arguments) {
                $attribute = isset($bounds['minimum']) ? 'Range' : 'Length';
                $attributes[] = $attribute . '(' . implode(', ', $arguments) . ')';
            }
            if (($field->required || count($attributes) > $beforeChecks) && $this->types->nullable($value)) {
                $attributes[] = 'NullableField';
            }
        }
        return $attributes ? '    #[' . self::PREFIX . implode(', ' . self::PREFIX, $attributes) . "]\n" : '';
    }
}
