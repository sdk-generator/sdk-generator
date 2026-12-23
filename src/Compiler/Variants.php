<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Generation\PhpLiteral;

/** Compile native unions once. Only an unambiguous tag may select a DTO. */
final class Variants
{
    /** @var array<int, string> */
    private array $selectors = [];
    /** @var array<int, string> A property union can provide its classes. A root response cannot. */
    private array $inferred = [];
    /** @var array<int, string> */
    private array $lists = [];

    public function __construct(private readonly Types $types, private readonly SchemaIndex $index) {}

    public function isUnion(Schema $schema): bool
    {
        return $schema->kind === Kind::AnyOf || $schema->kind === Kind::OneOf || $this->index->alternatives($schema) !== null;
    }

    /**
     * Preserve the identity of union branches even if two tagged records look identical.
     * @return array<int, true>
     */
    public function members(ApiContract $contract): array
    {
        $members = [];
        $visit = function (mixed $node) use (&$visit, &$members): void {
            if ($node instanceof Schema && $this->isUnion($node)) {
                foreach ($this->leaves($this->index->alternatives($node) ?? $node) as $branch) {
                    $members[spl_object_id($this->types->resolve($branch))] = true;
                }
            }
            foreach ((array) $node as $key => $value) {
                if ($key !== 'annotations' && $key !== 'default' && (is_array($value) || is_object($value))) {
                    $visit($value);
                }
            }
        };
        $visit($contract->models);
        $visit($contract->operations);
        return $members;
    }

    public function selector(Schema $schema): ?string
    {
        $id = spl_object_id($schema);
        return $this->inferred[$id] ?? $this->selectors[$id] ?? null;
    }

    public function compile(Schema $schema, string $hint, string $path): string
    {
        $objects = $lists = $types = [];
        $id = spl_object_id($schema);
        $union = $this->index->alternatives($schema) ?? $schema;
        foreach ($this->leaves($union) as $branch) {
            $value = $this->types->resolve($branch);
            switch ($value->kind) {
                case Kind::Null:
                    break;
                case Kind::Object:
                    $objects[spl_object_id($value)] = $branch;
                    break;
                case Kind::Array:
                    $lists[spl_object_id($value)] = $value;
                    break;
                default:
                    $type = Types::scalar($value->kind);
                    if ($type === 'mixed' || $type === null) {
                        return 'mixed';
                    }
                    $types[$type] = true;
            }
        }
        if ($objects) {
            $entries = [];
            foreach ($objects as $branch) {
                $value = $this->types->resolve($branch);
                if (!$value->properties) {
                    // A free-form object cannot be distinguished from an arbitrary record.
                    $entries = [];
                    break;
                }
                $option = 'Option' . (count($entries) + 1);
                $entries[$this->types->type($value, $branch->reference ?? $hint . $option, $path . '\\' . $option)] = $value;
            }
            if (count($entries) > 1 || $union->discriminator) {
                $selector = $this->choose($entries, $union, $id);
                if ($selector !== null) {
                    $this->selectors[$id] = $selector;
                } else {
                    $entries = [];
                }
            }
            if ($entries) {
                $types += $entries;
            } else {
                $types['\stdClass'] = true;
            }
        }
        if ($lists) {
            if (count($lists) === 1) {
                $list = $this->types->type(reset($lists), $hint . 'List', $path);
                $this->lists[$id] = $list;
                if (!$types) {
                    return $list;
                }
            }
            // Only a root response can select a typed list by its JSON shape.
            $types['array'] = true;
        }
        return $types ? implode('|', array_keys($types)) : 'null';
    }

    /**
     * @param array<int,true> $path
     * @return iterable<Schema>
     */
    private function leaves(Schema $schema, array $path = []): iterable
    {
        $id = spl_object_id($schema);
        if (isset($path[$id])) {
            throw new InvalidArgumentException('Recursive union without an intervening record or collection.');
        }
        $path[$id] = true;
        foreach ($schema->branches as $branch) {
            $value = $this->types->resolve($branch);
            if ($this->isUnion($value)) {
                yield from $this->leaves($this->index->alternatives($value) ?? $value, $path);
            } else {
                yield $branch;
            }
        }
    }

    /** @param array<string, Schema> $entries Fully qualified DTO names mapped to their schemas. */
    private function choose(array $entries, Schema $union, int $id): ?string
    {
        if (!$entries) {
            return null;
        }
        $field = $union->discriminator?->propertyName;
        $choices = [];
        foreach ($union->discriminator->mapping ?? [] as $tag => $name) {
            $target = $this->types->resolve($this->index->named($name));
            $class = array_search($target, $entries, true);
            if ($class === false) {
                throw new InvalidArgumentException("Invalid discriminator target $name.");
            }
            $choices[$tag] = $class . '::class';
        }
        $tags = $declared = $literals = [];
        foreach ($entries as $class => $record) {
            foreach ($record->properties as $property) {
                $declared[$property->wireName][$class] = true;
                if (!$property->required && $property->wireName !== $field) {
                    continue;
                }
                $tag = $this->types->fixedField($property, $asConstant);
                if ($tag !== null) {
                    $key = is_bool($tag) ? ($tag ? 'true' : 'false') : $tag;
                    $tags[$property->wireName][$class] = $key;
                    if ($asConstant) {
                        $literals[$property->wireName][$key] = $class . '::class';
                    }
                }
            }
        }
        if ($field !== null) {
            foreach ($entries as $class => $record) {
                $expression = $class . '::class';
                $implicit = $this->index->nameOf($record);
                if (in_array($expression, $choices, true)) {
                    if ($implicit !== null && isset($tags[$field][$class]) && $implicit === $tags[$field][$class]) {
                        $choices[$implicit] = $expression;
                    }
                    continue;
                }
                $tag = $tags[$field][$class] ?? $implicit;
                if ($tag === null || isset($choices[$tag])) {
                    throw new InvalidArgumentException("Ambiguous discriminator $field for $class.");
                }
                $choices[$tag] = $expression;
            }
            $missing = null;
        } else {
            $inferred = self::infer(array_keys($entries), $tags, $declared);
            if ($inferred === null) {
                return null;
            }
            [$field, $choices, $missing] = $inferred;
        }

        // Aliases, fallbacks and nested selections need the original explicit map.
        $fixed = $literals[$field] ?? [];
        if ($missing === null && count($entries) > 1 && count($fixed) === count($entries) && $fixed == $choices) {
            $this->inferred[$id] = '\SDKRuntime\Attributes\Discriminator(' . PhpLiteral::export($field) . ')';
        }
        return self::mapping($field, $choices, $missing);
    }

    /**
     * @param list<string> $classes
     * @param array<array-key, array<string, string|int>> $tags
     * @param array<array-key, array<string, true>> $declared
     * @return array{string, array<array-key, string>, ?string}|null
     */
    private static function infer(array $classes, array $tags, array $declared): ?array
    {
        foreach ($tags as $field => $values) {
            $missing = array_diff($classes, array_keys($values));
            if ($missing && (count($missing) !== 1 || isset($declared[$field][reset($missing)]) || array_diff($values, ['true', 'false']))) {
                continue;
            }
            $groups = [];
            foreach ($classes as $class) {
                if (isset($values[$class])) {
                    $groups[$values[$class]][] = $class;
                }
            }
            if (count($groups) < 2 && !$missing) {
                continue;
            }
            $rest = $tags;
            unset($rest[$field]);
            $choices = [];
            foreach ($groups as $value => $group) {
                $target = count($group) === 1 ? $group[0] . '::class' : self::infer($group, $rest, $declared);
                if ($target === null) {
                    continue 2;
                }
                $choices[$value] = is_string($target) ? $target : 'new ' . self::mapping(...$target);
            }
            return [(string) $field, $choices, $missing ? reset($missing) : null];
        }
        return null;
    }

    /** @param array<array-key, string> $choices */
    private static function mapping(string $field, array $choices, ?string $missing = null): string
    {
        $pairs = [];
        foreach ($choices as $tag => $class) {
            $pairs[] = PhpLiteral::export($tag) . ' => ' . $class;
        }
        $default = $missing === null ? '' : ", whenMissing: $missing::class";
        return '\SDKRuntime\Attributes\Discriminator(' . PhpLiteral::export($field) . ', [' . implode(', ', $pairs) . "]$default)";
    }

    public function response(Schema $schema, string &$type): string
    {
        $selector = $this->selectors[spl_object_id($schema)] ?? null;
        $list = $this->lists[spl_object_id($schema)] ?? null;
        $members = explode('|', $type);
        $objects = array_filter($members, static fn (string $member) => str_starts_with($member, '\\'));
        $scalars = array_diff($members, $objects, ['array']);
        if (!$scalars && $list && in_array('array', $members, true) && $objects) {
            $type = implode('|', [...$objects, $list]);
            $object = $selector ? "new $selector" : Types::target(reset($objects));
            return "['object' => $object, 'array' => $list::class]";
        }
        if (!$scalars && $selector && !in_array('array', $members, true)) {
            return "new $selector";
        }
        if (count($members) === 1) {
            return Types::target($type);
        }
        // The runtime has no scalar-or-record selector at a response root.
        $type = implode('|', [...$scalars, ...($objects ? ['\stdClass'] : []), ...(in_array('array', $members, true) ? ['array'] : [])]);
        return "'mixed'";
    }
}
