<?php
declare(strict_types=1);
namespace SDKGenerator\Generator\Parsing;

use SDKClient\ContentType;
use SDKClient\Serializers\{CsvSerializer, XmlSerializer, YamlSerializer};

/** Recognize representations and leave serialization to SDK Client. */
final class RawMediaSupport {
    public static function json(string $media): bool {
        return preg_match('~^application/(?:[a-z0-9!#$&^_.+\-]+\+)?json(?:\s*;[^\r\n]*)?$~iD', trim($media)) === 1;
    }
    public static function structured(string $media): bool
    {
        return in_array(ContentType::resolve($media), [XmlSerializer::class, YamlSerializer::class, CsvSerializer::class], true);
    }

    /** @param bool $wildcard A range such as `image/*` counts: a response may declare one, a request may not. */
    public static function rawMedia(string $media, bool $wildcard = false): bool {
        $base = strtolower(trim(explode(';', $media, 2)[0]));
        return !self::json($media) && ($wildcard || !str_contains($base, '*')) && !in_array($base, [FormSupport::MEDIA, FormSupport::MULTIPART], true)
            && preg_match("@^[!#$%&'*+.^_`|~a-z0-9-]+/[!#$%&'*+.^_`|~a-z0-9-]+(?:\\s*;[^\\r\\n]*)?$@iD", $media) === 1;
    }
    public static function supported(array $definition, string $media, array $document, bool $request): bool {
        if (!is_array($definition['schema'] ?? null) || !empty($definition['encoding'])) { return false; }
        try { $schema = SchemaReferences::raw($definition['schema'], $document); } catch (\InvalidArgumentException) { return false; }
        if (!self::rawMedia($media)) { return false; }
        if (($schema['format'] ?? null) === 'binary') { return $request && BinaryResponseSupport::supported(['schema' => $schema]); }
        return ($schema['type'] ?? null) === 'string'
            && ($schema['nullable'] ?? false) === false && ($schema['x-nullable'] ?? false) === false;
    }

    /** Select a default only. All other representations remain in the contract for the compiler. */
    public static function selected(array $content, array $document, bool $request): ?array
    {
        $selected = null;
        foreach ($content as $media => $definition) {
            if (!is_string($media) || !is_array($definition)) {
                continue;
            }
            if (self::json($media)) {
                return null;
            }
            if ($selected === null && self::supported($definition, $media, $document, $request)) {
                $selected = ['mediaType' => $media, 'schema' => $definition['schema']];
            }
        }
        return $selected;
    }
}
