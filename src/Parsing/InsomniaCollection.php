<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Parsing;

use InvalidArgumentException;

/**
 * Convert an Insomnia HTTP collection to the existing request-example format.
 *
 * @phpstan-type Pair array{key: string, ...}
 */
final class InsomniaCollection
{
    public const string TYPE = 'collection.insomnia.rest/5.0';

    private ?string $origin = null;
    /** @var list<string> */
    private array $notes = [];

    /**
     * @param array<string, mixed> $collection
     * @return array{item: list<array<string, mixed>>, info: array<string, string>, auth: array<string, mixed>|null}
     */
    public function toPostman(array $collection): array
    {
        $this->origin = null;
        $this->notes = [];
        $environment = is_array($collection['environments'] ?? null) ? $collection['environments'] : [];
        if (!empty($environment['subEnvironments'])) {
            // The export does not identify which environment to use to select a host.
            $environment = [];
        }
        if (!empty($collection['scripts'])) {
            $this->notes[] = 'Collection scripts are ignored.';
        }
        return [
            'info' => [
                'name' => self::name($collection, 'Insomnia API collection'),
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => self::auth($collection['authentication'] ?? null, 'collection'),
            'item' => $this->items($collection['collection'] ?? null, $environment, self::pairs($collection['headers'] ?? [])),
        ];
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * @param array<array-key, mixed> $environment
     * @param list<Pair> $headers
     * @return list<array<string, mixed>>
     */
    private function items(mixed $nodes, array $environment, array $headers): array
    {
        if (!is_array($nodes) || !array_is_list($nodes)) {
            throw new InvalidArgumentException('Insomnia collection entries must be a list.');
        }
        $items = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                throw new InvalidArgumentException('An Insomnia collection entry must be an object.');
            }
            $name = self::name($node, 'Insomnia request');
            $auth = self::auth($node['authentication'] ?? null, $name);
            $localHeaders = self::pairs($node['headers'] ?? []);
            $effectiveHeaders = self::mergeHeaders($headers, $localHeaders);
            if (isset($node['children'])) {
                if (!empty($node['scripts'])) {
                    $this->notes[] = "$name: folder scripts are ignored.";
                }
                $folderEnvironment = empty($node['environment']) && empty($node['kvPairData']) ? $environment : [];
                $items[] = [
                    'name' => $name,
                    'auth' => $auth,
                    'item' => $this->items($node['children'], $folderEnvironment, $effectiveHeaders),
                ];
                continue;
            }
            $method = $node['method'] ?? null;
            $url = $node['url'] ?? null;
            if (!is_string($method) || !is_string($url)) {
                throw new InvalidArgumentException("$name: an Insomnia HTTP request needs a method and URL.");
            }
            foreach ($effectiveHeaders as $header) {
                if (in_array(strtolower($header['key']), ['authorization', 'cookie'], true)) {
                    throw new InvalidArgumentException("$name: move credentials to the authentication settings and remove saved cookie headers.");
                }
            }
            $target = PostmanCollection::splitRaw($this->url($url, $environment, $name));
            $target['query'] = [...$target['query'], ...self::pairs($node['parameters'] ?? [])];
            $target['variable'] = self::pairs($node['pathParameters'] ?? []);
            $meta = $node['meta'] ?? null;
            $items[] = [
                'name' => $name,
                'event' => array_filter(is_array($node['scripts'] ?? null) ? $node['scripts'] : []),
                'request' => [
                    'method' => $method,
                    'url' => $target,
                    'auth' => $auth,
                    'header' => $effectiveHeaders,
                    'body' => self::body($node['body'] ?? null, $effectiveHeaders, $name),
                    'description' => is_array($meta) ? ($meta['description'] ?? null) : null,
                ],
                'response' => self::examples($node['examples'] ?? []),
            ];
        }
        return $items;
    }

    /** @param array<array-key, mixed> $environment */
    private function url(string $url, array $environment, string $where): string
    {
        if (preg_match('/^\{\{\s*(?:_\.)?(?<key>[a-zA-Z_]\w*)\s*\}\}/', $url, $match) === 1) {
            $key = $match['key'];
            $confidential = $environment['confidentialKeys'] ?? [];
            $data = $environment['data'] ?? null;
            $base = is_array($data) ? ($data[$key] ?? null) : null;
            $baseParts = is_string($base) ? parse_url($base) : false;
            if (!is_array($baseParts) || !isset($baseParts['host'])
                || isset($baseParts['query']) || isset($baseParts['fragment'])
                || (is_array($confidential) && in_array($key, $confidential, true))) {
                throw new InvalidArgumentException("$where: use an unambiguous public base environment URL for $key, or write the URL directly.");
            }
            $url = $base . substr($url, strlen($match[0]));
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || str_contains($url, '{{') || str_contains($url, '{%')) {
            throw new InvalidArgumentException("$where: use an HTTP URL with no credentials or unresolved Insomnia templates.");
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $origin = $scheme . '://' . strtolower($parts['host']) . ':' . $port;
        $this->origin ??= $origin;
        if ($origin !== $this->origin) {
            throw new InvalidArgumentException("$where: export a separate Insomnia collection for each HTTP origin.");
        }
        return $url;
    }

    /** @return array<string, mixed>|null */
    private static function auth(mixed $authentication, string $where): ?array
    {
        if (!is_array($authentication) || $authentication === []) {
            return null;
        }
        $type = $authentication['type'] ?? null;
        if ($type === 'none' || ($authentication['disabled'] ?? false)) {
            return ['type' => 'noauth'];
        }
        if ($type === 'basic' || ($type === 'bearer' && in_array($authentication['prefix'] ?? '', ['', 'Bearer'], true))) {
            return ['type' => $type];
        }
        $name = $authentication['key'] ?? null;
        $location = $authentication['addTo'] ?? 'header';
        if ($type === 'apikey') {
            if (!is_string($name) || $name === '' || strpbrk($name, '{}') !== false
                || !in_array($location, ['header', 'query'], true)
                || ($location === 'header' && preg_match('/^[!#$%&\'*+.^_`|~0-9a-z-]+$/iD', $name) !== 1)) {
                throw new InvalidArgumentException("$where: an Insomnia API key needs a literal header or query name.");
            }
            return ['type' => 'apikey', 'apikey' => ['key' => $name, 'in' => $location]];
        }
        throw new InvalidArgumentException("$where: supported Insomnia authentication types are Basic, Bearer and API key.");
    }

    /**
     * @param list<Pair> $headers
     * @return array<string, mixed>|null
     */
    private static function body(mixed $body, array $headers, string $where): ?array
    {
        if (!is_array($body) || $body === []) {
            return null;
        }
        $text = $body['text'] ?? null;
        $parameters = self::pairs($body['params'] ?? []);
        $mime = $body['mimeType'] ?? '';
        if ($mime === '') {
            foreach ($headers as $header) {
                if (strcasecmp($header['key'], 'Content-Type') === 0) {
                    $mime = $header['value'] ?? '';
                    break;
                }
            }
        }
        $media = is_string($mime) ? strtolower(trim(explode(';', $mime, 2)[0])) : '';
        if ($media === '' && isset($body['fileName'])) {
            $media = 'application/octet-stream';
        }
        return match ($media) {
            'multipart/form-data' => ['mode' => 'formdata', 'formdata' => $parameters],
            'application/x-www-form-urlencoded' => ['mode' => 'urlencoded', 'urlencoded' => $parameters],
            'application/octet-stream' => ['mode' => 'file'],
            '', 'text/plain', 'application/json' => ['mode' => 'raw', 'raw' => is_string($text) ? $text : '',
                'options' => ['raw' => ['language' => match ($media) {
                    'application/json' => 'json',
                    'text/plain' => 'text',
                    default => '',
                }]]],
            default => throw new InvalidArgumentException("$where: Insomnia body media type is not supported."),
        };
    }

    /** @return list<array<string, mixed>> */
    private static function examples(mixed $examples): array
    {
        $responses = [];
        foreach (is_array($examples) ? $examples : [] as $example) {
            if (!is_array($example) || !is_array($example['response'] ?? null)) {
                throw new InvalidArgumentException('An Insomnia example must contain a response.');
            }
            $response = $example['response'];
            $code = $response['statusCode'] ?? null;
            if (!is_int($code) || $code < 100 || $code > 599) {
                throw new InvalidArgumentException('An Insomnia response example must have an HTTP status code.');
            }
            $responses[] = [
                'code' => $code,
                'status' => $response['statusMessage'] ?? '',
                'name' => $example['name'] ?? '',
                'header' => self::pairs($response['headers'] ?? []),
                'body' => $response['body'] ?? '',
            ];
        }
        return $responses;
    }

    /** @return list<Pair> */
    private static function pairs(mixed $pairs): array
    {
        $result = [];
        foreach (is_array($pairs) ? $pairs : [] as $pair) {
            if (is_array($pair) && is_string($pair['name'] ?? null) && $pair['name'] !== '' && !($pair['disabled'] ?? false)) {
                $result[] = ['key' => $pair['name']] + $pair;
            }
        }
        return $result;
    }

    /**
     * @param list<Pair> $inherited
     * @param list<Pair> $local
     * @return list<Pair>
     */
    private static function mergeHeaders(array $inherited, array $local): array
    {
        $headers = [];
        foreach ([...$inherited, ...$local] as $header) {
            $headers[strtolower($header['key'])] = $header;
        }
        return array_values($headers);
    }

    /** @param array<array-key, mixed> $item */
    private static function name(array $item, string $default): string
    {
        return is_string($item['name'] ?? null) && trim($item['name']) !== '' ? $item['name'] : $default;
    }
}
