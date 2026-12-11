<?php
declare(strict_types=1);
$sdk = $argv[1] ?? throw new RuntimeException('Missing SDK.');
require $sdk . '/vendor/autoload.php';
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator') || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) { throw new RuntimeException('Body SDK needs independent stable dependencies.'); }
$process = proc_open([PHP_BINARY, $sdk . '/vendor/sdk-generator/sdk-runtime/tests/request-bodies-http-server.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) { throw new RuntimeException('Cannot start server.'); }
try {
    stream_set_timeout($pipes[1], 15); $port = trim((string) fgets($pipes[1]));
    if (!ctype_digit($port)) { throw new RuntimeException('Missing port.'); }
    $configuration = new \Example\BodySdk\Configuration(); $configuration->baseUrl = 'http://127.0.0.1:' . $port;
    \Example\BodySdk\Client::configure($configuration); $client = \Example\BodySdk\Client::current();
    $client->resource(\Example\BodySdk\Resources\Scalar::class)->post('valid');
    \Example\BodySdk\Optional::post(); \Example\BodySdk\Optional::post(null);
    $optional = $client->resource(\Example\BodySdk\Resources\Optional::class); $optional->post(0); $optional->post('text');
    $client->resource(\Example\BodySdk\Resources\NullResource::class)->post(null);
    $users = new \Example\BodySdk\Collections\UserArray([new \Example\BodySdk\DTOs\User((object) ['name' => 'Alice', 'readOnlyId' => 7])]);
    $listArguments = [new \Example\BodySdk\Params\Query\ListResource\ById\Post(body: 'separate'), new \Example\BodySdk\Headers\ListResource\ById\Post(XTest: 'header')];
    $client->resource(\Example\BodySdk\Resources\ListResource::class)->postById(7, $users, ...$listArguments);
    $client->resource(\Example\BodySdk\Resources\Map::class)->post(new \Example\BodySdk\DTOs\Scores((object) ['one' => 1]));
    $client->resource(\Example\BodySdk\Resources\Loose::class)->post([1, 'x', null]);
    $client->resource(\Example\BodySdk\Resources\Open::class)->post((object) ['nested' => [false, null]]);
    $client->resource(\Example\BodySdk\Resources\NeverResource::class)->post();
    try { $users[0]->name = 'x'; $client->resource(\Example\BodySdk\Resources\ListResource::class)->postById(7, $users, ...$listArguments); throw new RuntimeException('Invalid body mutation reached HTTP.'); } catch (UnexpectedValueException) {}
} finally { foreach ($pipes as $pipe) { fclose($pipe); } proc_terminate($process); proc_close($process); }
echo 'PUBLISHED_REQUEST_BODIES_SDK_HTTP_OK', PHP_EOL;
