<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

use InvalidArgumentException;
use SDKGenerator\Generator\Contract\SchemaDefinition;
use SDKGenerator\Generator\Contract\SchemaKind;

/**
 * Every enum of an SDK lives at the root of `Enums`, one class for each backing type and set of values. While the API is
 * generated, an enum is written as a token (`EnumToken` and a hash of its type and values), because its final name depends on
 * every other enum of the API: an enum takes the name of its schema, or of the property or parameter that declares it
 * (`StatusEnum`), and when two different enums would get the same name, none keeps the short one: each takes the name of what
 * owns it before (`OrderStatusEnum`, `RefundStatusEnum`). Once the API is generated, every token becomes its name.
 */
final class PhpEnumNames
{
    public const TOKEN = 'EnumToken';
    private const NOT_OWNERS = ['get', 'post', 'put', 'patch', 'delete', 'head', 'options', 'trace', 'query', 'header', 'headers', 'path', 'cookie', 'cookies', 'body'];

    /** @var array<string, array{schema: SchemaDefinition, uses: list<array{name: string, owner: list<string>, named: bool, where: string}>}> */
    private array $groups = [];
    /** @var array<string, string>|null Token => final class name. */
    private ?array $names = null;

    /**
     * The values an enum keeps: those of its list that satisfy its own rules, in their order.
     *
     * @return list<string|int>
     */
    public static function values(SchemaDefinition $schema): array
    {
        $values = [];
        foreach ($schema->enumValues as $value) {
            try { \SDKGenerator\Runtime\Constraints::validate($value, $schema->validation, 'enum'); }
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
     * The final class name of each token. An enum is named after its first named schema, or else after its first use. Names
     * that two enums would share are lengthened, for all of them, with the segments of their owners, from the nearest, until
     * every one is different.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $chosen = [];
        foreach ($this->groups as $token => $group) {
            $uses = $group['uses'];
            $named = array_values(array_filter($uses, static fn (array $use): bool => $use['named']));
            $chosen[$token] = ($named[0] ?? $uses[0]);
        }
        $depth = array_fill_keys(array_keys($chosen), 0);
        for ($round = 0; $round < 64; ++$round) {
            $names = [];
            foreach ($chosen as $token => $use) {
                $names[$token] = self::className($use['name'], array_slice($use['owner'], max(0, count($use['owner']) - $depth[$token])));
            }
            $byName = [];
            foreach ($names as $token => $name) {
                $byName[strtolower($name)][] = $token;
            }
            $clash = false;
            foreach ($byName as $tokens) {
                if (count($tokens) < 2) {
                    continue;
                }
                $grown = false;
                foreach ($tokens as $token) {
                    if ($depth[$token] < count($chosen[$token]['owner'])) {
                        ++$depth[$token];
                        $grown = true;
                    }
                }
                if (!$grown) {
                    // The same owner and name with different values (two operations of one route): number them, in order.
                    foreach (array_slice($tokens, 1) as $index => $token) {
                        $names[$token] = substr($names[$token], 0, -4) . ($index + 2) . 'Enum';
                    }
                    continue;
                }
                $clash = true;
            }
            if (!$clash) {
                return $this->names = $names;
            }
        }
        throw new InvalidArgumentException('Cannot give every enum a distinct name.');
    }

    /**
     * Replaces every token in the paths and contents of the files with its final name.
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
        $resolved = [];
        foreach ($files as $path => $content) {
            $resolved[strtr($path, $names)] = strtr($content, $names);
        }
        return $resolved;
    }

    /** @param list<string> $owner */
    private static function className(string $name, array $owner): string
    {
        $words = '';
        foreach ([...$owner, $name] as $segment) {
            $words .= self::pascal($segment);
        }
        $words = preg_replace('/(Item|Enum)$/', '', $words) ?? $words;
        if ($words === '' || preg_match('/^[A-Za-z_]/', $words) !== 1) {
            $words = 'Value' . $words;
        }
        return $words . 'Enum';
    }

    private static function pascal(string $segment): string
    {
        $latin = PhpNameTransliterator::latin($segment);
        $latin = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $latin) ?? $latin;
        $words = preg_split('/[^A-Za-z0-9]+/', $latin, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_map(static fn (string $word): string => ucfirst($word), $words));
    }
}
