<?php
declare(strict_types=1);
namespace SDKGenerator\Generator\Parsing;

use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;

/** Compile OpenAPI server defaults; the shared runtime retains URL execution policy. */
final class ServerUrl {
    public static function isSupported(string $url): bool {
        try { self::checked($url); return true; }
        catch (InvalidArgumentException) { return false; }
    }

    public static function expand(array $server): string {
        $url = $server['url'] ?? null;
        if (!is_string($url)) { throw new InvalidArgumentException('Server URL must be a string.'); }
        $variables = array_key_exists('variables', $server) ? $server['variables'] : [];
        if (!is_array($variables)) { throw new InvalidArgumentException('Server variables must be an object.'); }
        $bindings = [];
        foreach ($variables as $name => $variable) {
            if (!is_array($variable) || !array_key_exists('default', $variable) || !is_string($variable['default'])) {
                throw new InvalidArgumentException("Server variable '$name' requires a string default.");
            }
            if (array_key_exists('enum', $variable)) {
                $enum = $variable['enum'];
                if (!is_array($enum) || !array_is_list($enum) || $enum === [] || count(array_filter($enum, 'is_string')) !== count($enum)
                    || !in_array($variable['default'], $enum, true)) {
                    throw new InvalidArgumentException("Server variable '$name' requires a nonempty string enum containing its default.");
                }
            }
            $bindings['{' . $name . '}'] = $variable['default'];
        }
        preg_match_all('/\{([^{}]+)\}/', $url, $matches);
        foreach ($matches[1] as $name) {
            if (!array_key_exists('{' . $name . '}', $bindings)) { throw new InvalidArgumentException("Missing server variable '$name'."); }
        }
        return self::checked(strtr($url, $bindings));
    }

    /**
     * An absolute server must be literal HTTP(S); a relative one is kept as written, because the runtime resolves it
     * against the client base URL (so it is only checked for characters that could not form a path).
     */
    public static function checked(string $url): string {
        if ($url === '' || preg_match('/[\x00-\x20\x7f{}?#]/', $url) || str_starts_with($url, '//')) {
            throw new InvalidArgumentException('A server URL needs a plain path without whitespace, query or fragment.');
        }
        $uri = new Uri($url);
        if (!Uri::isAbsolute($uri)) {
            return $url;
        }
        if (!in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '' || $uri->getUserInfo() !== '') {
            throw new InvalidArgumentException('A server requires a literal HTTP(S) URL without credentials.');
        }
        return rtrim($url, '/');
    }

    public static function isRelative(string $url): bool {
        return !Uri::isAbsolute(new Uri($url));
    }

    public static function same(string $left, string $right): bool {
        return (string) new Uri($left) === (string) new Uri($right);
    }
}
