<?php

declare(strict_types=1);
require ($argv[1] ?? throw new RuntimeException('Missing SDK directory.')) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator') || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('Independent stable SDK required.');
}
$process = proc_open([PHP_BINARY, $argv[1] . '/vendor/sdk-generator/sdk-runtime/tests/parameter-content-http-server.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start HTTP server.');
}
try {
    stream_set_timeout($pipes[1], 15);
    $port = trim((string) fgets($pipes[1]));
    if (!ctype_digit($port)) {
        throw new RuntimeException('Missing port.');
    }
    $client = \Example\ContentSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('http://127.0.0.1:' . $port, headers: ['Cookie' => 'default=base'], securityCredentials: new \SDKGenerator\Runtime\Security\SecurityCredentials(['Key' => 'token+/=='])));
    $resource = $client->resource(\Example\ContentSdk\Resources\Items\BySelector::class);
    $path = new \Example\ContentSdk\PathParams\Items\BySelector\ByToken(selector: new \Example\ContentSdk\DTOs\Filter((object) ['code' => 'path/x', 'flag' => false]), token: 'a/b%');
    $query = static fn (string $verb): array => [
        'body' => new \Example\ContentSdk\DTOs\Payload((object) ['id' => 7, 'name' => 'query/x']),
        'records' => new \Example\ContentSdk\Collections\PayloadArray([new \Example\ContentSdk\DTOs\Payload((object) ['id' => 8, 'name' => 'row/x'])]),
        'empty' => new \TypedArray\StringArray([]), 'scalar' => '', 'active' => false, 'plain' => '100% / ñ', 'optional' => null,
        'values' => new ('Example\\ContentSdk\\DTOs\\Items\\BySelector\\ByToken\\' . $verb . '\\Query\\QueryValuesMap')((object) ['0' => 'zero']), // an array with key 0 would be a list
    ];
    $headers = static fn (): array => ['XJSON' => new \Example\ContentSdk\DTOs\Filter((object) ['code' => 'header/x', 'flag' => false]), 'XTrace' => 'h,/=x'];
    $cookies = ['session' => 'a+/b==', 'theme' => 'a/b'];
    $resource->getByToken($path, new \Example\ContentSdk\Params\Query\Items\BySelector\ByToken\Get(...$query('Get')),
        new \Example\ContentSdk\Headers\Items\BySelector\ByToken\Get(...$headers()), new \Example\ContentSdk\Params\Cookie\Items\BySelector\ByToken\Get(...$cookies));
    $body = new \Example\ContentSdk\DTOs\Payload((object) ['id' => 9, 'name' => 'body/x']);
    $post = new \Example\ContentSdk\Params\Query\Items\BySelector\ByToken\Post(...$query('Post'));
    $postHeaders = new \Example\ContentSdk\Headers\Items\BySelector\ByToken\Post(...$headers());
    $postCookies = new \Example\ContentSdk\Params\Cookie\Items\BySelector\ByToken\Post(...$cookies);
    $resource->postByToken($path, $body, $post, $postHeaders, $postCookies);
    $client->resource(\Example\ContentSdk\Resources\Scalar::class)->getById('Cat');
    $post->records[] = new \Example\ContentSdk\DTOs\Payload((object) ['id' => 10, 'name' => 'second']);
    unset($post->records[0]); $resource->postByToken($path, $body, $post, $postHeaders, $postCookies);
    try {
        $post->records[1]->name = '';
        $resource->postByToken($path, $body, $post, $postHeaders, $postCookies);
        throw new RuntimeException('Invalid mutation accepted.');
    } catch (UnexpectedValueException) {
    }
} finally {
    foreach ($pipes as $pipe) {
        fclose($pipe);
    } proc_terminate($process);
    proc_close($process);
}
echo 'PUBLISHED_PARAMETER_CONTENT_SDK_HTTP_OK', PHP_EOL;
