<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Contract\OperationDefinition;
use SDKGenerator\Generator\Contract\ParameterDefinition;
use SDKGenerator\Generator\Contract\PropertyDefinition;
use SDKGenerator\Generator\Contract\SchemaDefinition as Schema;
use SDKGenerator\Generator\Contract\SchemaKind as Kind;
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\QueryArraySupport;

/** One symbol table per package. Nested declarations are emitted lazily. */
final class Types
{
    private readonly SchemaIndex $index;
    private readonly Variants $variants;
    private readonly ParameterGroups $groups;
    /** @var array<string, string> */
    private array $parameters = [];
    /** @var array<string, string> */
    private array $collections = [];
    /** @var array<array-key, string> */
    private array $registered = [];
    /** @var array<string, true> */
    private array $used = [];
    /** @var array<int, string> */
    private array $extraMaps = [];
    /** @var array<array-key, string> Separate shape for bracket-indexed form and query lists. */
    private array $indexed = [];
    /** @var list<array{string, Schema, list<string>, true|list<array-key>, string, string, string}> */
    private array $queue = [];
    /** @var array<string, string> */
    private array $enums = [];

    public function __construct(ApiContract $contract, private readonly string $namespace)
    {
        $this->index = new SchemaIndex($contract);
        $this->groups = new ParameterGroups($contract);
        $this->variants = new Variants($this, $this->index);
        // Reserve explicit names first. A display title never displaces a public component.
        $named = $qualified = [];
        foreach ($contract->models as $model) {
            $schema = $this->resolve($model->schema);
            if ($model->schema->kind === Kind::Reference || $this->variants->isUnion($schema)) {
                continue;
            }
            $title = Names::componentTitle($model->name, $model->schema->title);
            if ($title === null) {
                $named[$model->name] = [$model->name, $schema];
            } else {
                $qualified[$model->name] = [$title, $schema];
            }
        }

        // Register in declaration order within each group, including shared enums.
        $models = $named + $qualified;
        $counts = $qualified ? array_count_values(array_column($models, 0)) : [];
        $shared = [];
        foreach ($models as $name => [$title, $schema]) {
            $id = spl_object_id($schema);
            if (($counts[$title] ?? 0) > 1 && $schema->kind === Kind::Object && $schema->properties
                && !$schema->discriminator && $this->index->named((string) $name) === $schema) {
                $members ??= $this->variants->members($contract);
                if (!isset($members[$id])) {
                    $schema = $shared[$title][$this->recordKey($schema)] ??= $schema;
                }
            }
            $this->registered[$id] = $this->type($schema, $title);
        }
    }

    /** Compare declarations strictly. Enum references must agree on both name and declaration. */
    private function recordKey(Schema $schema): string
    {
        $shape = (array) $schema;
        foreach ($schema->properties as $i => $field) {
            $type = $field->schema;
            if ($type->reference !== null && ($target = $this->index->named($type->reference))->enumValues) {
                $name = Names::componentTitle($type->reference, $target->title) ?? $type->reference;
                $shape['properties'][$i] = [$field->wireName, $field->required, ['reference' => [$name, $target]] + (array) $type];
            }
        }
        return serialize($shape);
    }

    public function resolve(Schema $schema): Schema
    {
        return $this->index->resolve($schema);
    }

    public function nullable(Schema $schema): bool
    {
        $schema = $this->index->resolve($schema, $nullable);
        if (!$nullable && in_array($schema->kind, [Kind::AnyOf, Kind::OneOf], true)) {
            $matches = 0;
            foreach ($schema->branches as $branch) {
                $this->index->resolve($branch, $allowsNull);
                $matches += (int) $allowsNull;
            }
            return $schema->kind === Kind::OneOf ? $matches === 1 : $matches > 0;
        }
        return $nullable;
    }

    public static function scalar(Kind $kind): ?string
    {
        return match ($kind) {
            Kind::String => 'string',
            Kind::Integer => 'int',
            Kind::Number => 'float',
            Kind::Boolean => 'bool',
            Kind::Null => 'null',
            Kind::Mixed => 'mixed',
            default => null,
        };
    }

    /** Single-valued boolean enums are normalized to a JSON Schema assertion by the reader. */
    public static function fixedValue(Schema $schema): string|bool|int|null
    {
        $value = $schema->validation['const'] ?? (count($schema->enumValues) === 1 ? $schema->enumValues[0] : null);
        if ($schema->kind === Kind::Boolean && is_string($schema->validation['jsonSchema'] ?? null)) {
            $constraint = json_decode($schema->validation['jsonSchema'], true, flags: JSON_THROW_ON_ERROR);
            $enum = is_array($constraint) ? $constraint['enum'] ?? [] : [];
            if (is_array($enum) && count($enum) === 1) {
                $value = $enum[0];
            }
        }
        return is_bool($value) || is_int($value) || is_string($value) ? $value : null;
    }

    /**
     * A discriminator can use an optional tag. Only a mandatory, bidirectional
     * literal can be emitted on every request.
     *
     * @param-out bool $asConstant
     */
    public function fixedField(PropertyDefinition $field, ?bool &$asConstant = null): string|int|bool|null
    {
        $schema = $this->index->resolve($field->schema, $nullable);
        $value = self::fixedValue($schema);
        $asConstant = false;
        if ($value === null || !$field->required || $nullable
            || $field->schema->readOnly || $field->schema->writeOnly || $schema->readOnly || $schema->writeOnly
            || $schema->pattern !== null || $schema->kind->value !== gettype($value)) {
            return $value;
        }

        $checks = $schema->validation;
        unset($checks['const']);
        if (is_bool($value)) {
            unset($checks['jsonSchema']);
        }
        if (is_string($value) && isset($checks['maxLength']) && strlen($value) <= $checks['maxLength']) {
            unset($checks['maxLength']);
        }
        $asConstant = !$checks;
        return $value;
    }

    /**
     * A plain object has no members to generate. Its owner enforces the bounds.
     * @return array<'minProperties'|'maxProperties'|'additionalProperties',mixed>|null
     */
    public static function objectRules(Schema $schema): ?array
    {
        if ($schema->kind !== Kind::Object || $schema->properties || $schema->additionalProperties || $schema->discriminator) {
            return null;
        }
        $rules = [];
        foreach ($schema->validation as $key => $limit) {
            if ($key !== 'minProperties' && $key !== 'maxProperties') {
                return null;
            }
            if ($key !== 'minProperties' || $limit !== 0) {
                $rules[$key] = $limit;
            }
        }
        if ($schema->additionalProperties === false) {
            $rules['additionalProperties'] = false;
        }
        return $rules;
    }

    /** References reuse their declaration. An inline enum is owned by its field, including list items. */
    public static function hasInlineEnum(Schema $schema): bool
    {
        return $schema->enumValues || $schema->items?->enumValues;
    }

    private function key(Schema $schema, string $path): int|string
    {
        $id = spl_object_id($schema);
        return $schema->items?->enumValues && $this->index->nameOf($schema) === null ? "$id:$path" : $id;
    }

    /** Return the non-null PHP type used in an operation signature. */
    public function type(Schema $schema, string $hint, string $path = ''): string
    {
        $schema = $this->resolve($schema);
        $id = $this->key($schema, $path);
        if (isset($this->registered[$id])) {
            return $this->registered[$id];
        }
        if ($schema->enumValues && in_array($schema->kind, [Kind::String, Kind::Integer], true)) {
            $values = $schema->enumValues;
            sort($values, SORT_STRING);
            $key = serialize([$path ?: $hint, $schema->kind, $values]);
            return $this->enums[$key] ??= $this->register($schema, $hint, 'Enums', path: $path);
        }
        if ($schema->kind === Kind::Boolean && is_bool($fixed = self::fixedValue($schema))) {
            return $this->registered[$id] = $fixed ? 'true' : 'false';
        }
        if (($builtin = self::scalar($schema->kind)) !== null) {
            return $builtin;
        }
        if ($this->variants->isUnion($schema)) {
            // A named union can be reached from several routes before its branches are emitted.
            if (($name = $this->index->nameOf($schema)) !== null) {
                $path = Names::schema(Names::componentTitle($name, $schema->title) ?? $name);
            }
            return $this->registered[$id] = $this->variants->compile($schema, $hint, $path ?: Names::schema($hint));
        }
        if (self::objectRules($schema) !== null) {
            return '\stdClass';
        }
        $collection = $schema->kind === Kind::Array || (!$schema->properties && $schema->additionalProperties);
        return $this->registered[$id] = $this->register($schema, $hint, $collection ? 'Collections' : 'DTOs', path: $path);
    }

    /** A property can be absent without accepting an explicit null. Do not initialize optional fields. */
    public function property(Schema $schema, string $hint, bool $indexed = false, string $owner = '', string $path = ''): string
    {
        $resolved = $this->resolve($schema);
        if ($owner !== '') {
            // Scalar and list enums use the same parent and field, e.g. V1\SetupIntents\PostUsage.
            $path .= (self::hasInlineEnum($schema) ? '' : '\\') . Names::type($hint);
            $hint = $owner . $hint;
        }
        // A flat named filter needs no second DTO for deepObject encoding.
        if ($indexed && $resolved->properties && $this->index->nameOf($resolved) !== null) {
            $indexed = array_any($resolved->properties, fn ($field) => self::scalar($this->resolve($field->schema)->kind) === null);
        }
        if ($indexed && ($resolved->kind === Kind::Array || ($resolved->properties && !$resolved->discriminator))) {
            $folder = $resolved->kind === Kind::Array ? 'Collections' : 'DTOs';
            $type = $this->indexed[$this->key($resolved, $path)] ??= $this->register($resolved, $hint, $folder, indexed: true, path: $path);
        } elseif ($indexed && in_array($resolved->kind, [Kind::AnyOf, Kind::OneOf], true)
            && array_any($resolved->branches, fn (Schema $branch) => $this->resolve($branch)->kind === Kind::Array)) {
            // A form can accept either a bracket-indexed list or a scalar such as the empty string.
            $parts = [];
            foreach ($resolved->branches as $branch) {
                $part = $this->resolve($branch);
                if ($part->kind !== Kind::Null) {
                    $parts[] = self::scalar($part->kind) ?? ($part->kind === Kind::Array
                        ? $this->property($part, $hint, true, path: $path)
                        : $this->type($part, $hint, $path));
                }
            }
            $type = $parts && !in_array('mixed', $parts, true) ? implode('|', array_unique($parts)) : 'mixed';
        } else {
            $type = $this->type($schema, $hint, $path);
        }
        if ($type === 'string' && $resolved->format === 'binary') {
            $type .= '|\Psr\Http\Message\UploadedFileInterface';
        }
        if ($type !== 'mixed' && $type !== 'null' && $this->nullable($schema)) {
            return str_contains($type, '|') ? "$type|null" : "?$type";
        }
        return $type;
    }

    /** Call type() before asking for the selector. */
    public function discriminator(Schema $schema): ?string
    {
        return $this->variants->selector($this->resolve($schema));
    }

    /**
     * PHP expression for ApiClient::call() and its corresponding return type.
     * @param-out string $returnType
     */
    public function response(Schema $schema, string $hint, ?string &$returnType = null, string $path = ''): string
    {
        $returnType = $this->type($schema, $hint, $path);
        $resolved = $this->resolve($schema);
        if ($this->variants->isUnion($resolved)) {
            return $this->variants->response($resolved, $returnType);
        }
        return self::target($returnType);
    }

    /** PHPStan requires an item type for untagged lists in heterogeneous unions. */
    public static function arrayDoc(string $type): string
    {
        $parts = explode('|', $type);
        $index = array_search('array', $parts, true);
        if ($index === false) {
            return '';
        }
        $parts[$index] = 'array<array-key, mixed>';
        return '    /** @var ' . implode('|', $parts) . " */\n";
    }

    public static function target(string $type): string
    {
        if ($type === 'true' || $type === 'false') {
            return "'bool'";
        }
        return str_starts_with($type, '\\') ? "$type::class" : PhpLiteral::export($type);
    }

    public function extraMap(Schema $schema, string $hint, string $path): string
    {
        return $this->extraMaps[spl_object_id($schema)] ??= $this->register($schema, $hint, 'Collections', path: $path);
    }

    /** @param array<array-key,string> $formats */
    public function form(Schema $schema, string $hint, array $formats, string $path = ''): string
    {
        $indexed = array_keys($formats, 'nested', true);
        return $indexed ? $this->register($this->resolve($schema), $hint, 'DTOs', indexed: $indexed, path: $path)
            : $this->type($schema, $hint, $path);
    }

    /** @return array<string,list<ParameterDefinition>> */
    public function groups(OperationDefinition $operation): array
    {
        return $this->groups->of($operation);
    }

    /** @param list<ParameterDefinition> $parameters */
    public function parameterGroup(string $location, string $hint, array $parameters, string $route = ''): string
    {
        $folder = match ($location) {
            'path' => 'Path', 'query' => 'Query', 'header' => 'Headers', 'cookie' => 'Cookies',
            default => throw new InvalidArgumentException("Invalid parameter location $location."),
        };
        $shared = $this->groups->sharedName($parameters);
        if ($shared !== null && isset($this->parameters[$shared])) {
            return $this->parameters[$shared];
        }
        $properties = $csv = $indexed = [];
        foreach ($parameters as $parameter) {
            $properties[] = new PropertyDefinition($parameter->wireName, $parameter->schema, $parameter->required);
            if ($parameter->serialization->style === 'deepObject') {
                $indexed[] = $parameter->wireName;
            } elseif (($location === 'path' || $location === 'query')
                && $this->resolve($parameter->schema)->kind === Kind::Array
                && QueryArraySupport::format($parameter->serialization, $location) === 'csv') {
                $csv[] = $parameter->wireName;
            }
        }
        $record = new Schema(Kind::Object, properties: $properties);
        $write = ParameterEncoding::method($location, $parameters, $this);
        $path = $shared ?? ($route ? $route . '\\' . $folder : $hint);
        $type = $this->register($record, $shared ?? $hint, $folder, $csv, $indexed, $write, $path);
        if ($shared !== null) {
            $this->parameters[$shared] = $type;
        }
        return $type;
    }

    /**
     * @param list<string> $csv
     * @param true|list<array-key> $indexed Bracket-indexed fields, or every nested field in this record.
     */
    private function register(
        Schema $schema,
        string $hint,
        string $folder,
        array $csv = [],
        true|array $indexed = [],
        string $write = '',
        string $path = '',
    ): string {
        if ($folder === 'Collections' && ($name = $this->commonCollection($schema, $indexed === true))) {
            if (isset($this->collections[$name])) {
                return $this->collections[$name];
            }
            $common = $hint = $name;
        }
        $flat = Names::type($hint);
        if ($path === '') {
            $path = $folder === 'Enums' ? $flat : Names::schema($hint);
        }
        $base = $folder . '\\' . ($folder === 'DTOs' || $folder === 'Enums' ? $path : $flat);
        $name = $base;
        for ($i = 2; isset($this->used[strtolower($name)]); ++$i) {
            $name = $base . $i;
        }
        $this->used[strtolower($name)] = true;
        // A disambiguated parent owns its nested records and its collection names.
        $suffix = substr($name, strlen($base));
        $this->queue[] = [$name, $schema, $csv, $indexed, $write, $flat . $suffix, $path . $suffix];
        $type = '\\' . $this->namespace . '\\' . $name;
        if (isset($common)) {
            $this->collections[$common] = $type;
        }
        return $type;
    }

    /** Pure scalar collections have no per-operation behavior. Named components keep their identity. */
    private function commonCollection(Schema $schema, bool $indexed): ?string
    {
        if ($this->index->nameOf($schema) !== null && !$schema->properties) {
            return null;
        }
        $list = $schema->kind === Kind::Array;
        $item = $list ? $schema->items : $schema->additionalProperties;
        $name = 'Value';
        if ($item instanceof Schema) {
            $resolved = $this->resolve($item);
            if ($resolved->enumValues || $resolved->format === 'binary' || self::fixedValue($resolved) !== null
                || self::scalar($resolved->kind) === null) {
                return null;
            }
            $name = ($this->nullable($item) ? 'Nullable' : '') . ucfirst($resolved->kind->value);
        }
        return $name . ($list && !$indexed ? 's' : 'Map');
    }

    /** @return iterable<string, string> */
    public function files(): iterable
    {
        $records = new Record($this);
        // A rendered record can enqueue further declarations, including recursive references.
        for ($i = 0; isset($this->queue[$i]); ++$i) {
            [$name, $schema, $csv, $indexed, $write, $flat, $path] = $this->queue[$i];
            $parts = explode('\\', $name);
            $class = array_pop($parts);
            $folder = $parts[0];
            $body = match ($folder) {
                'Enums' => self::enumeration($class, $schema),
                'Collections' => $this->collection($class, $schema, $indexed === true, $path),
                default => $records->emit($class, $schema, $folder, $csv, $indexed, $write, $flat, $path),
            };
            $namespace = $this->namespace . '\\' . implode('\\', $parts);
            yield 'src/' . str_replace('\\', '/', $name) . '.php' => PhpFile::render($namespace, $class, $body);
        }
    }

    private static function enumeration(string $class, Schema $schema): string
    {
        $cases = [];
        $backing = self::scalar($schema->kind);
        foreach ($schema->enumValues as $value) {
            if ((!is_string($value) && !is_int($value)) || get_debug_type($value) !== $backing || isset($values[$value])) {
                throw new InvalidArgumentException("Duplicate or incompatible enum value in $class.");
            }
            $values[$value] = true;
            $name = $base = Names::type((string) $value);
            for ($i = 2; isset($cases[strtolower($name)]); ++$i) {
                $name = $base . $i;
            }
            $cases[strtolower($name)] = "    case $name = " . PhpLiteral::export($value) . ';';
        }
        return "enum $class: $backing\n{\n" . implode("\n", $cases) . "\n}";
    }

    private function collection(string $class, Schema $schema, bool $indexed, string $path): string
    {
        $list = $schema->kind === Kind::Array;
        $item = $list ? $schema->items : $schema->additionalProperties;
        // FormSerializer already indexes nested records. Force keys only for scalar items.
        $scalarItems = !$item instanceof Schema || self::scalar($this->resolve($item)->kind) !== null;
        $base = $list && !($indexed && $scalarItems) ? 'TypedCollection' : 'TypedMap';
        $element = '';
        if ($item instanceof Schema) {
            $itemPath = $item->enumValues && $this->index->nameOf($schema) === null ? $path : $path . '\\Item';
            $type = $this->property($item, $class . 'Item', $indexed, path: $itemPath);
            $element = self::arrayDoc($type);
            if ($selector = $this->discriminator($item)) {
                $element .= "    #[$selector]\n";
            }
            $element .= "    protected $type \$type;\n";
        }
        return "final class $class extends \\TypedArray\\$base\n{\n$element}";
    }
}
