<?php
declare(strict_types=1);

require ($argv[1] ?? throw new RuntimeException('Pass the installed SDK directory.')) . '/vendor/autoload.php';

if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator')) {
    throw new RuntimeException('The generated SDK must run without the generator.');
}

$transport = new class implements \SDKGenerator\Runtime\Transport\TransportInterface {
    public array $calls = [];
    public function send(string $method, string $url, array $headers, ?string $body): \SDKGenerator\Runtime\Transport\HttpResponse
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        return new \SDKGenerator\Runtime\Transport\HttpResponse(204, '');
    }
};
$config = new \Example\SeparateSdk\Configuration();
$config->baseUrl = 'https://example.test';
$config->transport = $transport;
\Example\SeparateSdk\SeparateSDK::configure($config);

\Example\SeparateSdk\V1\Customers::get(
    query: new \Example\SeparateSdk\Params\Query\V1\Customers\Get(email: 'a@b.com', limit: 20),
);
\Example\SeparateSdk\V1\Customers::post(
    new \Example\SeparateSdk\Bodies\Form\V1\Customers\Post(email: 'a@b.com', name: 'Ana'),
);
$body = new \Example\SeparateSdk\DTOs\V3\Senders\Post();
$body->nickname = 'Ana';
\Example\SeparateSdk\V3\Senders::post($body);
\Example\SeparateSdk\V3\Senders::post(
    $body,
    headers: new \Example\SeparateSdk\Headers\V3\Senders\Post(onBehalfOf: 'subuser'),
);
\Example\SeparateSdk\Things::postByQuery(
    'abc',
    query: new \Example\SeparateSdk\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']),
    headers: new \Example\SeparateSdk\Headers\Things\ByQuery\Post(onBehalfOf: 'subuser'),
    cookies: new \Example\SeparateSdk\Params\Cookie\Things\ByQuery\Post(session: 'sid'),
);
if ($transport->calls[0]['url'] !== 'https://example.test/v1/customers?email=a%40b.com&limit=20'
    || $transport->calls[1]['body'] !== 'email=a%40b.com&name=Ana'
    || $transport->calls[1]['headers']['Content-Type'] !== 'application/x-www-form-urlencoded'
    || $transport->calls[2]['body'] !== '{"nickname":"Ana"}'
    || isset($transport->calls[2]['headers']['on-behalf-of'])
    || $transport->calls[3]['headers']['on-behalf-of'] !== 'subuser'
    || $transport->calls[4]['url'] !== 'https://example.test/things/abc?tags=a&tags=b'
    || $transport->calls[4]['headers']['Cookie'] !== 'session=sid') {
    throw new RuntimeException('Default inputs lost their HTTP location or encoding.');
}
echo "INSTALLED_DEFAULT_INPUTS_OK\n";
