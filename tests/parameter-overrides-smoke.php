<?php

declare(strict_types=1);
require ($argv[1] ?? throw new RuntimeException('Missing SDK directory.')) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator') || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('Independent stable SDK required.');
}
$process = proc_open([PHP_BINARY, __DIR__ . '/parameter-overrides-http-server.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start HTTP server.');
}
try {
    stream_set_timeout($pipes[1], 15);
    $port = trim((string) fgets($pipes[1]));
    if (!ctype_digit($port)) {
        throw new RuntimeException('Missing HTTP port.');
    }
    $client = \Example\OverrideSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('http://127.0.0.1:' . $port));
    $resource = $client->resource(\Example\OverrideSdk\Resources\Items::class);
    // The query and the headers each have their own `selector`: the location of the class tells them apart.
    $resource->getById('a', new \Example\OverrideSdk\Params\Query\Items\ById\Get(selector: [0], body: 'query body'),
        new \Example\OverrideSdk\Headers\Items\ById\Get(selector: 'hdr'), new \Example\OverrideSdk\Params\Cookie\Items\ById\Get(theme: 'dark'));
    $post = new \Example\OverrideSdk\Params\Query\Items\ById\Post(selector: 'x/y', body: 'query body');
    $resource->postById('a', new \Example\OverrideSdk\DTOs\Form((object) ['name' => 'body name']), $post,
        new \Example\OverrideSdk\Headers\Items\ById\Post(selector: 'h'), new \Example\OverrideSdk\Params\Cookie\Items\ById\Post(theme: 'dark'));
    // A list has no hook and a call only serializes; a scalar parameter checks its rule where it is assigned.
    try {
        $post->selector = '';
        throw new RuntimeException('Invalid POST mutation accepted.');
    } catch (UnexpectedValueException) {
    }
} finally {
    foreach ($pipes as $pipe) {
        fclose($pipe);
    } proc_terminate($process);
    proc_close($process);
}
echo 'PUBLISHED_PARAMETER_OVERRIDE_HTTP_OK', PHP_EOL;
