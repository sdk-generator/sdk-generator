<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Contract\PropertyDefinition;
use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Parsing\DeclarativeSchemaRules;

/** Resolve aliases without walking the contract for every property. Object fields remain lazy. */
final class SchemaIndex
{
    /** @var array<string, Schema> */
    private array $schemas = [];
    /** @var array<int, Schema> */
    private array $objects = [];
    /** @var array<int, array<int, Schema>> Shared recursive intersections. */
    private array $intersections = [];
    /** @var array<int, true> */
    private array $expanding = [];

    /** @var array<int, Schema> */
    private array $alternatives = [];

    /** @var array<int, string> */
    private array $names = [];

    public function __construct(ApiContract $contract)
    {
        foreach ($contract->models as $model) {
            if (isset($this->schemas[$model->name])) {
                throw new InvalidArgumentException("Duplicate model {$model->name}.");
            }
            $this->schemas[$model->name] = $model->schema;
        }

        // A declared object may be the target of an OpenAPI discriminator.
        // Flatten allOf on the leaves. PHP does not allow property types to narrow in a subclass.
        $children = [];
        foreach ($this->schemas as $name => $schema) {
            if ($schema->kind !== Kind::Reference) {
                $this->names[spl_object_id($this->resolve($schema))] = (string) $name;
            }
            if ($schema->kind === Kind::AllOf) {
                foreach ($schema->branches as $part) {
                    if ($part->kind === Kind::Reference) {
                        $parent = $this->resolve($part);
                        if ($parent->discriminator && $parent->kind === Kind::Object) {
                            $children[spl_object_id($parent)][$name] = true;
                        }
                    }
                }
            }
        }
        foreach ($this->schemas as $baseName => $schema) {
            if (!$schema->discriminator || !in_array($schema->kind, [Kind::Object, Kind::AllOf], true)) {
                continue;
            }
            $base = $this->resolve($schema);
            $id = spl_object_id($base);
            $members = $children[$id] ?? [];
            foreach ($schema->discriminator->mapping as $name) {
                $child = $this->resolve($this->named($name));
                // RAML subtypes with no extra fields can be aliases of the base itself.
                // Keep their record shape but never dispatch from that leaf back to the base.
                if ($base === $child && $baseName !== $name) {
                    $child = $this->schemas[$name] = new Schema(
                        Kind::Object, nullable: $base->nullable, properties: $base->properties,
                        additionalProperties: $base->additionalProperties, validation: $base->validation,
                    );
                    $this->names[spl_object_id($child)] = $name;
                }
                if ($child->kind !== Kind::Object
                    || array_diff(array_column($base->properties, 'wireName'), array_column($child->properties, 'wireName'))) {
                    throw new InvalidArgumentException("$name does not contain the fields of the discriminator base.");
                }
                $members[$name] = true;
            }
            if ($members) {
                $branches = [];
                foreach ($members as $name => $_) {
                    $branches[] = new Schema(Kind::Reference, reference: (string) $name);
                }
                $this->alternatives[$id] = new Schema(Kind::OneOf, branches: $branches, discriminator: $schema->discriminator);
            }
        }
    }

    /** Dispatch to the declared leaf DTOs without a synthetic wrapper. */
    public function alternatives(Schema $schema): ?Schema
    {
        return $this->alternatives[spl_object_id($schema)] ?? null;
    }

    public function nameOf(Schema $schema): ?string
    {
        return $this->names[spl_object_id($schema)] ?? null;
    }

    public function named(string $name): Schema
    {
        return $this->schemas[$name] ?? throw new InvalidArgumentException("Unknown model $name.");
    }

    /** @param-out bool $nullable */
    public function resolve(Schema $schema, ?bool &$nullable = null): Schema
    {
        $nullable = $schema->nullable;
        while (true) {
            if ($schema->kind === Kind::AnyOf && count($schema->branches) === 2
                && !$schema->validation && !$schema->discriminator) {
                [$left, $right] = $schema->branches;
                if ($left->kind === Kind::Null || $right->kind === Kind::Null) {
                    $schema = $left->kind === Kind::Null ? $right : $left;
                    $nullable = true;
                    continue;
                }
            }
            if ($schema->kind !== Kind::Reference) {
                break;
            }
            $name = $schema->reference;
            if ($name === null || isset($seen[$name])) {
                throw new InvalidArgumentException("Missing or cyclic schema alias $name.");
            }
            $seen[$name] = true;
            $schema = $this->named($name);
            $nullable = $nullable || $schema->nullable;
        }
        if ($schema->kind === Kind::AllOf) {
            $id = spl_object_id($schema);
            $schema = $this->objects[$id] ??= $this->combine($schema, $id);
            $nullable = $nullable || $schema->nullable;
        }
        if ($schema->kind === Kind::Null || $schema->kind === Kind::Mixed) {
            $nullable = true;
        }
        return $schema;
    }

    /** The same field can be narrowed by several allOf branches. Never discard an assertion. */
    private function intersect(Schema $left, Schema $right, string $name): Schema
    {
        if ($left == $right) {
            return $left;
        }
        $a = $this->resolve($left, $aNull);
        $b = $this->resolve($right, $bNull);
        if ($a->kind === Kind::Mixed || $b->kind === Kind::Mixed) {
            [$generic, $specific] = $a->kind === Kind::Mixed ? [$a, $b] : [$b, $a];
            if (!$generic->validation && !$generic->enumValues) {
                return $specific;
            }
            $rules = $generic->validation;
            if ($generic->enumValues) {
                $rules['enum'] = $generic->enumValues;
            }
            return new Schema(
                $specific->kind, $aNull && $bNull, $specific->format, $specific->reference,
                $specific->items, $specific->properties, $specific->enumValues, $specific->additionalProperties,
                self::conjoin($specific->validation, $rules, $name), $specific->branches, $specific->pattern,
                $specific->readOnly, $specific->default, $specific->hasDefault, $specific->writeOnly,
                $specific->title, $specific->description, $specific->discriminator, $specific->annotations,
            );
        }
        if ($a->kind !== $b->kind || ($a->pattern && $b->pattern && $a->pattern !== $b->pattern)) {
            throw new InvalidArgumentException("Conflicting allOf field $name ({$a->kind->value} and {$b->kind->value}).");
        }
        if ($a->kind === Kind::Object) {
            if (!$a->properties && !$a->validation && $a->additionalProperties === null && !$a->discriminator) {
                return $right;
            }
            if (!$b->properties && !$b->validation && $b->additionalProperties === null && !$b->discriminator) {
                return $left;
            }
            return $this->intersections[spl_object_id($a)][spl_object_id($b)] ??= new Schema(Kind::AllOf, branches: [$left, $right]);
        }
        $enum = $a->enumValues ?: $b->enumValues;
        if ($a->enumValues && $b->enumValues) {
            $enum = array_values(array_filter($enum, static fn ($value) => in_array($value, $b->enumValues, true)));
            if (!$enum) {
                throw new InvalidArgumentException("Disjoint enum values at $name.");
            }
        }
        $rules = self::conjoin($a->validation, $b->validation, $name);
        if ($a->branches || $b->branches) {
            throw new InvalidArgumentException("Conflicting allOf unions at $name.");
        }
        return new Schema(
            $a->kind,
            nullable: $aNull && $bNull,
            format: $a->format ?? $b->format,
            items: $a->items && $b->items ? $this->intersect($a->items, $b->items, $name) : ($a->items ?? $b->items),
            enumValues: $enum,
            validation: $rules,
            pattern: $a->pattern ?? $b->pattern,
            readOnly: $left->readOnly || $right->readOnly || $a->readOnly || $b->readOnly,
            writeOnly: $left->writeOnly || $right->writeOnly || $a->writeOnly || $b->writeOnly,
        );
    }

    /**
     * @param array<string,mixed> $rules
     * @param array<string,mixed> $other
     * @return array<string,mixed>
     */
    private static function conjoin(array $rules, array $other, string $name): array
    {
        foreach ($other as $key => $rule) {
            $rules[$key] = !isset($rules[$key]) || $rules[$key] === $rule ? $rule : match ($key) {
                'jsonSchema' => is_string($rules[$key]) && is_string($rule) ? DeclarativeSchemaRules::conjoin($rules[$key], $rule)
                    : throw new InvalidArgumentException("Invalid schema constraint at $name."),
                'minimum', 'exclusiveMinimum', 'minLength', 'minItems', 'minProperties' => max($rule, $rules[$key]),
                'maximum', 'exclusiveMaximum', 'maxLength', 'maxItems', 'maxProperties' => min($rule, $rules[$key]),
                default => throw new InvalidArgumentException("Conflicting $key at $name."),
            };
        }
        return $rules;
    }

    /** Merge object members once, preserving order, required fields and additional properties. */
    private function combine(Schema $schema, int $id): Schema
    {
        if (isset($this->expanding[$id]) || !$schema->branches) {
            throw new InvalidArgumentException('Recursive or empty allOf.');
        }
        $this->expanding[$id] = true;
        try {
            $fields = [];
            $rules = $schema->validation;
            $additional = null;
            $nullable = true;
            foreach ($schema->branches as $part) {
                $part = $this->resolve($part, $allowsNull);
                $nullable = $nullable && $allowsNull;
                if ($part->kind !== Kind::Object) {
                    if (count($schema->branches) === 1) {
                        return $part;
                    }
                    if (($part->kind === Kind::AnyOf || $part->kind === Kind::OneOf) && !$part->validation) {
                        // A union listing this very child as a branch describes dispatch, not a second record.
                        foreach ($part->branches as $choice) {
                            if ($choice->reference !== null && $this->named($choice->reference) === $schema) {
                                continue 2;
                            }
                        }
                    }
                    throw new InvalidArgumentException("Expected object branches in allOf, found {$part->kind->value}.");
                }
                foreach ($part->properties as $field) {
                    $name = $field->wireName;
                    $previous = $fields[$name] ?? null;
                    if (!$previous) {
                        $fields[$name] = $field;
                        continue;
                    }
                    $value = $this->intersect($previous->schema, $field->schema, $name);
                    $fields[$name] = new PropertyDefinition($name, $value, $previous->required || $field->required);
                }
                $rules = self::conjoin($rules, $part->validation, 'allOf');
                $extra = $part->additionalProperties;
                if ($extra instanceof Schema && $additional instanceof Schema && $extra != $additional) {
                    throw new InvalidArgumentException('Conflicting additionalProperties in allOf.');
                }
                if ($additional === null || $additional === true || $extra === false) {
                    $additional = $extra ?? $additional;
                }
            }
            return new Schema(
                Kind::Object,
                nullable: $schema->nullable || $nullable,
                properties: array_values($fields),
                additionalProperties: $additional,
                validation: $rules,
                readOnly: $schema->readOnly,
                writeOnly: $schema->writeOnly,
                discriminator: $schema->discriminator,
            );
        } finally {
            unset($this->expanding[$id]);
        }
    }
}
