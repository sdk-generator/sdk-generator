<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

use InvalidArgumentException;

/** Derive an optional, readable SDK root namespace from OpenAPI info.title. */
final class PhpApiNameResolver
{
    public static function fromTitle(string $title): string
    {
        $latin = PhpNameTransliterator::latin($title);
        $words = preg_split('/[^A-Za-z0-9]+/', trim($latin), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            throw new InvalidArgumentException("Cannot derive PHP SDK namespace from title: $title");
        }
        $name = implode('', array_map(static fn (string $word): string => ucfirst(strtolower($word)), $words));
        if (preg_match('/^[0-9]/', $name) === 1) {
            $name = 'Api' . $name; // a title that starts with a number (`22`, `3D Secure`)
        }
        if (in_array(strtolower($name), ['class','interface','trait','enum','namespace','abstract','final',
            'readonly','string','int','float','bool','void','object','mixed','never','null','false','true'], true)) {
            throw new InvalidArgumentException("Reserved PHP SDK namespace from title: $title");
        }
        return $name;
    }
}
