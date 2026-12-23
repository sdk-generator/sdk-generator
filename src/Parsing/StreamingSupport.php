<?php
declare(strict_types=1);
namespace SDKGenerator\Generator\Parsing;

/** Recognizes response media the runtime delivers lazily as a \Generator (one item per line, record or event). */
final class StreamingSupport {
    public static function encoding(?string $media): ?string
    {
        return match (\SDKClient\ContentType::resolve($media ?? '')) {
            \SDKClient\Streaming\JsonLines::class => 'jsonl',
            \SDKClient\Streaming\JsonSequence::class => 'json-seq',
            \SDKClient\Streaming\ServerSentEvents::class => 'sse',
            default => null,
        };
    }

    /**
     * Prefer JSON as the default. Otherwise use the first declared stream.
     * The item schema is `itemSchema` (OpenAPI 3.2) or, as most documents write it, `schema`; Server-Sent Events may have none.
     *
     * @param array<string, mixed> $content
     * @return array{mediaType: string, schema: ?array<string, mixed>}|null
     */
    public static function selected(array $content): ?array {
        $selected = null;
        foreach (array_keys($content) as $media) {
            if (RawMediaSupport::json($media)) { return null; }
            if ($selected === null && self::encoding($media) !== null) {
                $selected = $media;
            }
        }
        if ($selected === null) { return null; }
        $definition = $content[$selected];
        if (!is_array($definition)) { return null; }
        $schema = $definition['itemSchema'] ?? $definition['schema'] ?? null;
        if ($schema !== null && !is_array($schema)) { return null; }
        return ['mediaType' => $selected, 'schema' => $schema];
    }
}
