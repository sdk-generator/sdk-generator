<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Parsing;

use InvalidArgumentException;

/** The HTTP client matches media types without parameters. Distinct MIME types keep their own contracts. */
final class AlternativesSupport
{
    /**
     * @param array<string,mixed> $content
     * @return array<string,mixed>
     */
    public static function select(array $content, string $where): array
    {
        if (count($content) < 2) {
            return $content;
        }

        $selected = [];
        foreach ($content as $media => $definition) {
            $mime = strtolower(trim(explode(';', (string) $media, 2)[0]));
            $previous = $selected[$mime] ?? null;
            if ($previous === null) {
                $selected[$mime] = $media;
                continue;
            }

            $current = self::version($media);
            $last = self::version($previous);
            $comparison = $current !== null && $last !== null ? version_compare($current, $last) : 0;
            if ($comparison !== 0) {
                if ($comparison > 0) {
                    $selected[$mime] = $media;
                }
            } elseif (($definition['schema'] ?? null) !== ($content[$previous]['schema'] ?? null)
                || ($definition['itemSchema'] ?? null) !== ($content[$previous]['itemSchema'] ?? null)) {
                $kind = RawMediaSupport::json($media) ? 'JSON ' : '';
                throw new InvalidArgumentException("Conflicting {$kind}schemas across media types at $where ($previous, $media).");
            }
        }
        return array_intersect_key($content, array_flip($selected));
    }

    public static function version(string $media): ?string
    {
        return preg_match('/;\s*version\s*=\s*"?(\d+(?:\.\d+)*)"?\s*(?:;|$)/i', $media, $match) === 1 ? $match[1] : null;
    }
}
