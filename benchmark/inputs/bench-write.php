<?php
declare(strict_types=1);

// Request preparation only: same in-memory transport, exact wire bytes checked every call.
[, $mode, $scenario, $directory, $calls] = $argv;
require $directory . '/vendor/autoload.php';
$calls = (int) $calls;
$expected = match ($scenario) {
    'form' => ['https://example.test/v1/customers', 'email=a%40b.com&name=Ana', 'application/x-www-form-urlencoded'],
    'json' => ['https://example.test/v1/users?notify=true', '{"email":"a@b.com","name":"Ana"}', 'application/json'],
    'query-header-cookie' => ['https://example.test/things/abc?tags=a&tags=b', null, null],
};
$transport = new class($expected, $scenario) implements \SDKGenerator\Runtime\Transport\TransportInterface {
    public function __construct(private array $expected, private string $scenario) {}
    public function send(string $method, string $url, array $headers, ?string $body): \SDKGenerator\Runtime\Transport\HttpResponse
    {
        if ($method !== 'POST' || $url !== $this->expected[0] || $body !== $this->expected[1]
            || ($headers['Content-Type'] ?? null) !== $this->expected[2]
            || ($this->scenario === 'json' && ($headers['X-Request-Id'] ?? null) !== 'alta-001')
            || ($this->scenario === 'query-header-cookie' && (($headers['on-behalf-of'] ?? null) !== 'subuser' || ($headers['Cookie'] ?? null) !== 'session=sid'))) {
            throw new RuntimeException('Request preparation changed the HTTP contract.');
        }
        return new \SDKGenerator\Runtime\Transport\HttpResponse(204, '');
    }
};
$started = hrtime(true);
$configuration = new Inputs\Configuration();
$configuration->baseUrl = 'https://example.test';
$configuration->transport = $transport;
$client = Inputs\Client::connect($configuration);
if ($scenario === 'form') {
    $api = $client->resource(Inputs\Resources\V1\Customers::class);
    $body = $mode === 'legacy'
        ? new Inputs\Requests\V1\Customers\Post((object) ['email' => 'a@b.com', 'name' => 'Ana'])
        : new Inputs\Bodies\Form\V1\Customers\Post(email: 'a@b.com', name: 'Ana');
    $call = static fn () => $api->post($body);
} elseif ($scenario === 'json') {
    $api = $client->resource(Inputs\Resources\V1\Users::class);
    if ($mode === 'legacy') {
        $params = new Inputs\PostParams\V1\Users((object) ['notify' => true, 'X-Request-Id' => 'alta-001', 'body' => (object) ['name' => 'Ana', 'email' => 'a@b.com']]);
        $call = static fn () => $api->post($params);
    } else {
        $body = new Inputs\DTOs\User();
        $body->name = 'Ana';
        $body->email = 'a@b.com';
        $query = new Inputs\Params\Query\V1\Users\Post(notify: true);
        $headers = new Inputs\Headers\V1\Users\Post(XRequestId: 'alta-001');
        $call = static fn () => $api->post($body, query: $query, headers: $headers);
    }
} else {
    $api = $client->resource(Inputs\Resources\Things::class);
    if ($mode === 'legacy') {
        $params = new Inputs\PostParams\Things\ByQuery((object) ['tags' => ['a', 'b'], 'on-behalf-of' => 'subuser', 'session' => 'sid']);
        $call = static fn () => $api->postByQuery('abc', $params);
    } else {
        $query = new Inputs\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']);
        $headers = new Inputs\Headers\Things\ByQuery\Post(onBehalfOf: 'subuser');
        $cookies = new Inputs\Params\Cookie\Things\ByQuery\Post(session: 'sid');
        $call = static fn () => $api->postByQuery('abc', query: $query, headers: $headers, cookies: $cookies);
    }
}
$init = (hrtime(true) - $started) / 1e6;
$firstStarted = hrtime(true);
$call();
$first = (hrtime(true) - $firstStarted) / 1e6;
for ($i = 0; $i < 200; ++$i) { $call(); }
gc_collect_cycles();
$memory = memory_get_usage();
$started = hrtime(true);
for ($i = 0; $i < $calls; ++$i) { $call(); }
echo json_encode(['tool' => $mode, 'scenario' => 'write/' . $scenario, 'calls' => $calls,
    'init_ms' => $init, 'first_call_ms' => $first, 'us_per_call' => (hrtime(true) - $started) / 1000 / $calls,
    'mem_growth_kib' => (memory_get_usage() - $memory) / 1024, 'php_peak_kib' => memory_get_peak_usage() / 1024], JSON_THROW_ON_ERROR), "\n";
