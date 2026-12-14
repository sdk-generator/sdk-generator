<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\SchemaDefinition;
use SDKGenerator\Generator\Contract\SchemaKind;

/**
 * Every enum of an SDK lives in `Enums`, one class for each backing type and set of values. While the API is generated, an
 * enum is written as a token (`EnumToken` and a hash of its type and values), because its final name depends on every other
 * enum of the API: an enum takes the name of its schema, or of the property or parameter that declares it (`RoleEnum`), and
 * when two different enums would get the same name, none keeps it: they go in a folder of that name, each named after what
 * owns it (`Status\\CreditNoteEnum`, `Status\\RefundEnum`). Once the API is generated, every token becomes its name.
 */
final class PhpEnumNames
{
    public const TOKEN = 'EnumToken';
    private const NOT_OWNERS = ['get', 'post', 'put', 'patch', 'delete', 'head', 'options', 'trace', 'query', 'header', 'headers', 'path', 'cookie', 'cookies', 'body'];

    /** @var array<string, array{schema: SchemaDefinition, uses: list<array{name: string, owner: list<string>, named: bool, where: string}>}> */
    private array $groups = [];
    /** @var array<string, string>|null Token => final name below Enums (`RoleEnum`, `Status\\CreditNoteEnum`). */
    private ?array $names = null;

    /**
     * The values an enum keeps: those of its list that satisfy its own rules, in their order.
     *
     * @return list<string|int>
     */
    public static function values(SchemaDefinition $schema): array
    {
        $values = [];
        $rules = $schema->validation;
        if ($schema->kind === SchemaKind::String && $schema->pattern !== null) {
            $rules['pattern'] = $schema->pattern;
        }
        foreach ($schema->enumValues as $value) {
            try { \SDKGenerator\Runtime\Constraints::validate($value, $rules, 'enum'); }
            catch (\UnexpectedValueException) { continue; }
            if (!is_string($value) && !is_int($value)) {
                throw new InvalidArgumentException('Only string/integer backed enums are supported.');
            }
            $values[] = $value;
        }
        return $values;
    }

    /** The class an enum is written as until every enum of the API is known. */
    public static function token(SchemaDefinition $schema): string
    {
        $values = self::values($schema);
        sort($values);
        $backing = $schema->kind === SchemaKind::Integer ? 'int' : 'string';
        return self::TOKEN . substr(hash('sha256', $backing . json_encode($values, JSON_THROW_ON_ERROR)), 0, 20);
    }

    /**
     * Records a use of an enum and returns its token. `$name` is the schema, property or parameter it is named after, and
     * `$owner` what holds it, from the outermost (`['Orders', 'Post', 'Body']`).
     *
     * @param list<string> $owner
     */
    public function use(SchemaDefinition $schema, string $name, array $owner, bool $named, string $where): string
    {
        $token = self::token($schema);
        // The method and the place of a parameter (`Get`, `Query`) do not tell two enums apart as well as their route does.
        $owner = array_values(array_filter(
            array_map(static fn (string $segment): string => preg_replace('/(?<=.)Item$/', '', $segment) ?? $segment, $owner),
            static fn (string $segment): bool => !in_array(strtolower($segment), self::NOT_OWNERS, true),
        ));
        $this->groups[$token] ??= ['schema' => $schema, 'uses' => []];
        if ($named && !$this->hasNamedUse($token)) {
            // A named schema gives the enum its schema, its description and its case order.
            $this->groups[$token]['schema'] = $schema;
        }
        $this->groups[$token]['uses'][] = ['name' => $name, 'owner' => $owner, 'named' => $named, 'where' => $where];
        $this->names = null;
        return $token;
    }

    private function hasNamedUse(string $token): bool
    {
        foreach ($this->groups[$token]['uses'] as $use) {
            if ($use['named']) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string, array{schema: SchemaDefinition, uses: list<array{name: string, owner: list<string>, named: bool, where: string}>}> */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * The final name of each token, below `Enums` (`RoleEnum`, `Status\\CreditNoteEnum`). An enum is named after its first
     * named schema, or else after its first property or parameter, or else after the first list of it. A name no other enum
     * would take stays at the root of `Enums`. Enums that would share a name go in a folder of that name, each named after its
     * owner: the last words of the owner's name that no other owner in the folder ends with, at least two of them (all, when
     * the owner's name is shorter). Owners that are the same take a number, in order (`Status\\ItemsEnum`, `Status\\Items2Enum`).
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $byName = [];
        $chosen = [];
        foreach ($this->groups as $token => $group) {
            $uses = $group['uses'];
            // A named schema first; else a property or parameter before the items of a list (`status` before `historyItem`).
            $named = array_values(array_filter($uses, static fn (array $use): bool => $use['named']));
            $single = array_values(array_filter($uses, static fn (array $use): bool => preg_match('/Item$/', $use['name']) !== 1));
            $chosen[$token] = $named[0] ?? $single[0] ?? $uses[0];
            $byName[strtolower(self::stem($chosen[$token]['name']))][] = $token;
        }
        $names = [];
        foreach ($byName as $tokens) {
            if (count($tokens) === 1) {
                $names[$tokens[0]] = self::stem($chosen[$tokens[0]]['name']) . 'Enum';
                continue;
            }
            $folder = self::stem($chosen[$tokens[0]]['name']);
            $owners = [];
            foreach ($tokens as $token) {
                // An enum nothing owns (a schema at the root) is named after itself, and takes a number if another is too.
                $owners[$token] = self::words($chosen[$token]['owner']) ?: [$folder];
            }
            $classes = [];
            foreach ($owners as $token => $words) {
                $count = count($words);
                $length = min(2, $count);
                for (; $length < $count; ++$length) {
                    $suffix = array_slice($words, -$length);
                    $unique = true;
                    foreach ($owners as $other => $otherWords) {
                        if ($other !== $token && array_map('strtolower', array_slice($otherWords, -$length)) === array_map('strtolower', $suffix)) {
                            $unique = false;
                            break;
                        }
                    }
                    if ($unique) {
                        break;
                    }
                }
                $class = implode('', array_slice($words, -$length));
                if ($class === '' || preg_match('/^[A-Za-z_]/', $class) !== 1) {
                    $class = 'Value' . $class;
                }
                $base = $class;
                for ($number = 2; isset($classes[strtolower($class)]); ++$number) {
                    $class = $base . $number;
                }
                $classes[strtolower($class)] = true;
                $names[$token] = $folder . '\\' . $class . 'Enum';
            }
        }
        return $this->names = $names;
    }

    /**
     * Replaces every token in the paths and contents of the files with its final name. A class whose name took a folder
     * (an enum, or a list of one) moves to that folder's namespace.
     *
     * @param array<string, string> $files
     * @return array<string, string>
     */
    public function resolve(array $files): array
    {
        $names = $this->names();
        if ($names === []) {
            return $files;
        }
        $paths = array_map(static fn (string $name): string => str_replace('\\', '/', $name), $names);
        $resolved = [];
        foreach ($files as $path => $content) {
            if (!str_contains($content, self::TOKEN) && !str_contains($path, self::TOKEN)) {
                $resolved[$path] = $content;
                continue;
            }
            $content = strtr($content, $names);
            $declared = '/^((?:final |abstract |readonly )*(?:enum|class) )([A-Za-z0-9_]+(?:\\\\[A-Za-z0-9_]+)+)/m';
            if (preg_match($declared, $content, $match) === 1) {
                $parts = explode('\\', $match[2]);
                $class = (string) array_pop($parts);
                $content = (string) preg_replace($declared, '${1}' . $class, $content, 1);
                $content = (string) preg_replace('/^namespace ([^;]+);/m', 'namespace $1\\' . implode('\\\\', $parts) . ';', $content, 1);
            }
            $resolved[strtr($path, $paths)] = $content;
        }
        return $resolved;
    }

    /** The name an enum takes from a schema, property or parameter name, without `Enum`, `Item` or `Enum` at its end. */
    private static function stem(string $name): string
    {
        $stem = self::pascal($name);
        $stem = preg_replace('/(?<=.)(Item|Enum)$/', '', $stem) ?? $stem;
        if ($stem === '' || preg_match('/^[A-Za-z_]/', $stem) !== 1) {
            $stem = 'Value' . $stem;
        }
        return $stem;
    }

    /**
     * The words of an owner's name, outermost first (`['payment_methods', 'CardDetails']` → Payment, Methods, Card, Details).
     *
     * @param list<string> $owner
     * @return list<string>
     */
    private static function words(array $owner): array
    {
        $words = [];
        foreach ($owner as $segment) {
            foreach (preg_split('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', self::pascal($segment), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $words[] = $word;
            }
        }
        return $words;
    }

    private static function pascal(string $segment): string
    {
        $latin = PhpNameTransliterator::latin($segment);
        $latin = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $latin) ?? $latin;
        $words = preg_split('/[^A-Za-z0-9]+/', $latin, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_map(static fn (string $word): string => ucfirst($word), $words));
    }
}
