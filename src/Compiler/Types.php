<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\ApiContract;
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
    /** @var array<string, string> */
    private array $parameters = [];
    /** @var array<string, string> A namespace directory has one spelling on all filesystems. */
    private array $directories = [];
    /** @var array<string, string> */
    private array $collections = [];
    /** @var array<array-key, string> */
    private array $registered = [];
    /** @var array<string, true> */
    private array $used = [];
    /** @var array<array-key, string> Separate shape for bracket-indexed form and query lists. */
    private array $indexed = [];
    /** @var list<array{string, Schema, list<string>, true|list<array-key>, string, string, string, string}> */
    private array $queue = [];
    private int $ordered;
    /** @var array<string, array<string, array<string, string>>> */
    private array $enums = [];
    /** @var array<string, array<string, string>> Enum paths by record and wire name. */
    private array $enumPaths = [];

    public function __construct(ApiContract $contract, private readonly string $namespace)
    {
        $this->index = new SchemaIndex($contract);
        $this->variants = new Variants($this, $this->index);
        // Explicit reference paths take precedence over display titles.
        $qualified = [];
        foreach ($contract->models as $model) {
            $schema = $this->resolve($model->schema);
            if ($model->schema->kind === Kind::Reference || $this->variants->isUnion($schema)) {
                continue;
            }
            $title = Names::componentTitle($model->name, $model->schema->title);
            if ($title === null) {
                $this->registered[spl_object_id($schema)] = $this->type($schema, $model->name, Names::schema($model->name));
                continue;
            }
            $folder = $schema->enumValues ? 'Enums' : 'DTOs';
            $qualified[$folder . '\\' . Names::schema($title)][] = [$model, $schema, $title];
        }

        foreach ($qualified as $base => $components) {
            $occupied = isset($this->used[strtolower($base)]);
            $groups = [];
            foreach ($components as [$model, $schema, $title]) {
                $key = spl_object_id($schema);
                if ($schema->enumValues) {
                    $key = self::enumKey($schema);
                } elseif (count($components) > 1 && $schema->kind === Kind::Object && $schema->properties
                    && !$schema->discriminator && $this->index->named($model->name) === $schema) {
                    $members ??= $this->variants->members($contract);
                    if (!isset($members[$key])) {
                        $key = $this->recordKey($schema);
                    }
                }
                $groups[$key][] = [$model, $schema, $title];
            }

            // Only independent or merged declarations compete for the root.
            $needsRoute = $occupied || (count($groups) > 1 && count(array_filter($groups,
                static fn (array $group) => count($group) > 1 || empty($group[0][0]->origin['parent'])
            )) > 1);
            $paths = [];
            $plain = $occupied ? array_find($contract->models, static fn ($item) => $item->name === $components[0][2]) : null;
            foreach ($groups as $group) {
                [$model, $schema, $title] = $group[0];
                if ($plain && isset($this->registered[spl_object_id($plain->schema)])
                    && serialize($plain->schema) === serialize($schema)) {
                    $this->registerAliases($group, $this->registered[spl_object_id($plain->schema)]);
                    continue;
                }
                $path = Names::schema($title);
                if (count($groups) > 1 || $occupied) {
                    $path = Names::componentPath($model, $path, count($group) > 1, $needsRoute);
                    if ($path === null) {
                        continue;
                    }
                }
                $paths[$path][] = $group;
            }
            foreach ($paths as $path => $siblings) {
                foreach ($siblings as $group) {
                    [, $schema, $title] = $group[0];
                    $target = $path;
                    if (count($siblings) > 1 || ($occupied && $path === Names::schema($title))) {
                        $owner = array_find($group, static fn (array $entry) =>
                            !empty($entry[0]->origin['path']) || (count($group) > 1 && !$schema->enumValues && !empty($entry[0]->origin['parent']))
                        );
                        if ($owner === null) {
                            // An unused component has no route to disambiguate it. Resolve indirect uses lazily.
                            continue;
                        }
                        $target = Names::distinguish($owner[0], $path, count($group) > 1);
                    }
                    $this->registerAliases($group, $this->type($schema, $title, $target));
                }
            }
        }
        $this->ordered = count($this->queue);
    }

    /** @param list<array{0: mixed, 1: Schema, 2: string}> $group */
    private function registerAliases(array $group, string $type): void
    {
        foreach ($group as [, $alias]) {
            $this->registered[spl_object_id($alias)] = $type;
        }
    }

    private static function enumKey(Schema $schema): string
    {
        $values = $schema->enumValues;
        sort($values, SORT_STRING);
        return serialize([$schema->kind, $values]);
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

    private function key(Schema $schema, string $field): int|string
    {
        $id = spl_object_id($schema);
        return $field !== '' && $schema->items?->enumValues && $this->index->nameOf($schema) === null ? "$id:$field" : $id;
    }

    /** Return the non-null PHP type used in an operation signature. */
    public function type(Schema $schema, string $hint, string $path = '', string $field = ''): string
    {
        $schema = $this->resolve($schema);
        $id = $this->key($schema, $field);
        if (isset($this->registered[$id])) {
            return $this->registered[$id];
        }
        if ($schema->enumValues && in_array($schema->kind, [Kind::String, Kind::Integer], true)) {
            $key = self::enumKey($schema);
            $choices = &$this->enums[$key];
            if ($field === '') {
                $name = $path !== '' && $this->index->nameOf($schema) === null ? $path : $hint;
                return $choices['named'][$name] ??= $this->register($schema, $hint, 'Enums', path: $path);
            }
            $declared = $choices['named'][$path] ?? $choices['named'][ucfirst($field)]
                ?? ($schema->title ? ($choices['named'][Names::type($schema->title)] ?? null) : null);
            $path = $choices['names'][$field] ?? $path;
            return $declared ?? $choices['named'][$path] ?? $choices['inline'][$path]
                ??= $this->register($schema, $hint, 'Enums', path: $path);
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
        return $this->registered[$id] = $this->register($schema, $hint, $collection ? 'Collections' : 'DTOs', path: $path, field: $field);
    }

    /**
     * Equal representations reuse one declaration. A different inline body keeps its media subtype.
     * @template T of Schema|null
     * @param array<string, T> $schemas
     * @return iterable<string,array{T,string}>
     */
    public static function representations(array $schemas, string $route): iterable
    {
        $seen = $paths = [];
        foreach ($schemas as $mime => $schema) {
            if (count($schemas) === 1 || !$schema || $schema->reference !== null) {
                yield $mime => [$schema, $route];
                continue;
            }
            $index = array_search($schema, $seen);
            if ($index === false) {
                $index = count($seen);
                $seen[] = $schema;
                $subtype = explode('/', $mime, 2)[1] ?? $mime;
                $paths[$index] = $index === 0 ? $route : $route . '\\' . Names::type(explode(';', $subtype, 2)[0]);
            }
            yield $mime => [$seen[$index], $paths[$index]];
        }
    }

    /** A property can be absent without accepting an explicit null. Do not initialize optional fields. */
    public function property(Schema $schema, string $hint, bool $indexed = false, string $owner = '', string $path = '', string $field = ''): string
    {
        $resolved = $this->resolve($schema);
        if ($owner !== '') {
            if ($schema->enumValues) {
                $path = $this->enumPaths[$path][$field] ?? $path . Names::type($hint);
            } else {
                $path .= '\\' . Names::type($hint);
                if (!$schema->items?->enumValues) {
                    $field = '';
                }
            }
            $hint = $owner . $hint;
        }
        // A flat named filter needs no second DTO for deepObject encoding.
        if ($indexed && $resolved->properties && $this->index->nameOf($resolved) !== null) {
            $indexed = array_any($resolved->properties, fn ($field) => self::scalar($this->resolve($field->schema)->kind) === null);
        }
        if ($indexed && ($resolved->kind === Kind::Array || ($resolved->properties && !$resolved->discriminator))) {
            $folder = $resolved->kind === Kind::Array ? 'Collections' : 'DTOs';
            $type = $this->indexed[$this->key($resolved, $field)] ??= $this->register($resolved, $hint, $folder, indexed: true, path: $path, field: $field);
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
            $type = $this->type($schema, $hint, $path, $field);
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

    /** @param array<array-key,string> $formats */
    public function form(Schema $schema, string $hint, array $formats, string $path = ''): string
    {
        $indexed = array_keys($formats, 'nested', true);
        return $indexed ? $this->register($this->resolve($schema), $hint, 'DTOs', indexed: $indexed, path: $path)
            : $this->type($schema, $hint, $path);
    }

    /** @param list<ParameterDefinition> $parameters */
    public function parameterGroup(string $location, array $parameters, string $path): string
    {
        $folder = match ($location) {
            'path' => 'Path', 'query' => 'Query', 'header' => 'Headers', 'cookie' => 'Cookies',
            default => throw new InvalidArgumentException("Invalid parameter location $location."),
        };
        if ($location === 'path' && isset($this->parameters[$path])) {
            return $this->parameters[$path];
        }
        $properties = $csv = $indexed = [];
        foreach ($parameters as $parameter) {
            $properties[] = new PropertyDefinition($parameter->wireName, $parameter->schema, $location !== 'path' && $parameter->required);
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
        $type = $this->register($record, $folder, $folder, $csv, $indexed, $write, $path);
        if ($location === 'path') {
            $this->parameters[$path] = $type;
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
        string $field = '',
    ): string {
        if ($folder === 'Collections' && ($name = $this->commonCollection($schema, $indexed === true))) {
            if (isset($this->collections[$name])) {
                return $this->collections[$name];
            }
            $common = $path = $hint = $name;
        }
        $flat = Names::type($hint);
        if ($path === '') {
            $path = $folder === 'Enums' ? $flat : Names::schema($hint);
        }
        $segments = explode('\\', $path);
        $class = array_pop($segments);
        $base = $folder;
        foreach ($segments as $segment) {
            $directory = $base . '\\' . $segment;
            $base = $this->directories[strtolower($directory)] ??= $directory;
        }
        $name = $base . '\\' . $class;
        if (isset($this->used[strtolower($name)])) {
            throw new InvalidArgumentException("Ambiguous declaration $name ($hint).");
        }
        $this->used[strtolower($name)] = true;
        if (in_array($folder, ['Path', 'Query', 'Headers', 'Cookies'], true)) {
            $path .= '\\' . $folder;
        }
        $this->queue[] = [$name, $schema, $csv, $indexed, $write, $flat, $path, $field];
        $type = '\\' . $this->namespace . '\\' . $name;
        if (isset($common)) {
            $this->collections[$common] = $type;
        }
        return $type;
    }

    /** Inline lists of a declared DTO share that DTO's path. Named collections keep their own identity. */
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
            if ($list && !$indexed && $item->reference !== null && !$this->nullable($item)) {
                $type = $this->registered[spl_object_id($resolved)] ?? '';
                $prefix = "\\{$this->namespace}\\DTOs\\";
                if (str_starts_with($type, $prefix) && !str_contains($type, '|')) {
                    return substr($type, strlen($prefix)) . 'Array';
                }
            }
            if ($resolved->enumValues || $resolved->format === 'binary' || self::fixedValue($resolved) !== null
                || self::scalar($resolved->kind) === null) {
                return null;
            }
            $name = ($this->nullable($item) ? 'Nullable' : '') . ucfirst($resolved->kind->value);
        }
        return $name . ($list && !$indexed ? 's' : 'Map');
    }

    /** Resolve collisions before emitting imports. Only direct fields can claim a top-level name. */
    private function indexFields(): void
    {
        $fields = $members = $nested = $schemaOwners = [];
        foreach ($this->queue as $i => [$name, $schema, , , , , $path]) {
            $declared = $i < $this->ordered;
            $title = $declared && str_contains($path, '\\')
                ? Names::componentTitle($this->index->nameOf($schema) ?? '', null) ?? $schema->title
                : null;
            foreach ($schema->properties as $field) {
                $choice = $field->schema->items ?? $field->schema;
                $wire = $field->wireName;
                if (!$choice->enumValues) {
                    // A plain source_type field still owns its spelling when the last writer is removed.
                    if ($declared) {
                        $fields[Names::type($wire)] ??= [];
                    }
                    continue;
                }
                $key = self::enumKey($choice);
                $member = Names::type($wire);
                $fields[$member][$key] = $wire;
                if (!$declared) {
                    if ($field->schema->title && str_starts_with($name, 'Query\\')) {
                        $this->enumPaths[$path][$wire] = Names::type($field->schema->title) . $member;
                    }
                    continue;
                }
                $schemaOwners[$key][$wire] ??= [$path, $member];
                if ($title && str_ends_with($path, '\\' . Names::type($title))) {
                    $flat = Names::type($title . '_' . $wire);
                    $this->enumPaths[$path][$wire] = $flat;
                    $nested[$flat][$key][] = [$path, $wire];
                } elseif (!str_contains($path, '\\')) {
                    if (isset($this->used[strtolower('Enums\\' . $path . $member)])
                        && !isset($this->enums[$key]['named'][$path . $member])) {
                        $this->enumPaths[$path][$wire] = $path . '\\' . $member;
                    } else {
                        $members[$path . $member] = [$path, $wire, $key];
                    }
                }
            }
        }

        foreach ($nested as $flat => $choices) {
            foreach ($choices as $key => $owners) {
                if (count($choices) > 1 || (isset($members[$flat]) && $members[$flat][2] !== $key)) {
                    foreach ($owners as [$path, $wire]) {
                        $this->enumPaths[$path][$wire] = $path . Names::type($wire);
                    }
                }
            }
        }

        // Source.type must never take over the name of an incompatible source_type.
        foreach (array_intersect_key($members, $fields) as $flat => [$path, $wire, $key]) {
            $choices = $fields[$flat];
            if (isset($choices[$key])) {
                continue;
            }
            $this->enumPaths[$path][$wire] = $path . '\\' . Names::type($wire);
            if (count($choices) === 1 && !isset($this->used[strtolower('Enums\\' . $flat)])) {
                $this->enums[array_key_first($choices)]['names'][reset($choices)] = $flat;
            }
        }

        // Only declared schemas can lend a field name to other routes.
        foreach ($schemaOwners as $key => $choices) {
            foreach ($choices as $wire => [$path, $member]) {
                $this->enums[$key]['names'][$wire] ??= $this->enumPaths[$path][$wire] ?? $path . $member;
            }
        }
    }

    /** @return iterable<string, string> */
    public function files(): iterable
    {
        // Keep schema precedence. Visit route parents in a stable order without reordering API methods.
        $routes = array_splice($this->queue, $this->ordered);
        usort($routes, static fn (array $a, array $b) => $a[0] <=> $b[0]);
        array_push($this->queue, ...$routes);
        unset($routes);

        $this->indexFields();
        $records = new Record($this);
        // A rendered record can enqueue further declarations, including recursive references.
        for ($i = 0; isset($this->queue[$i]); ++$i) {
            [$name, $schema, $csv, $indexed, $write, $flat, $path, $field] = $this->queue[$i];
            $parts = explode('\\', $name);
            $class = array_pop($parts);
            $folder = $parts[0];
            $body = match ($folder) {
                'Enums' => self::enumeration($class, $schema),
                'Collections' => $this->collection($class, $schema, $indexed === true, $path, $field),
                default => $records->emit($class, $schema, $folder, $csv, $indexed, $write, $flat, $path),
            };
            $namespace = $this->namespace . '\\' . implode('\\', $parts);
            yield 'src/' . str_replace('\\', '/', $name) . '.php' => PhpFile::render($namespace, $class, $body);
        }
        $this->ordered = count($this->queue);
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

    private function collection(string $class, Schema $schema, bool $indexed, string $path, string $field): string
    {
        $list = $schema->kind === Kind::Array;
        $item = $list ? $schema->items : $schema->additionalProperties;
        // FormSerializer already indexes nested records. Force keys only for scalar items.
        $scalarItems = !$item instanceof Schema || self::scalar($this->resolve($item)->kind) !== null;
        $base = $list && !($indexed && $scalarItems) ? 'TypedCollection' : 'TypedMap';
        $element = '';
        if ($item instanceof Schema) {
            $itemPath = $path . '\\Item';
            if ($item->enumValues && $field !== '') {
                $parent = substr($path, 0, (int) strrpos($path, '\\'));
                $itemPath = $this->enumPaths[$parent][$field] ?? $parent . $class;
            }
            $type = $this->property($item, $class . 'Item', $indexed, path: $itemPath, field: $field);
            $element = self::arrayDoc($type);
            if ($selector = $this->discriminator($item)) {
                $element .= "    #[$selector]\n";
            }
            $element .= "    protected $type \$type;\n";
        }
        return "final class $class extends \\TypedArray\\$base\n{\n$element}";
    }
}
