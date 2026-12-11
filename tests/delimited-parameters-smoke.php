<?php
declare(strict_types=1);
$sdk = $argv[1] ?? throw new RuntimeException('Missing SDK directory.');
require $sdk . '/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator')
    || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('Delimited SDK must run independently with stable runtime.');
}
$server = $sdk . '/vendor/sdk-generator/sdk-runtime/tests/delimited-http-server.php';
$process = proc_open([PHP_BINARY, $server], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) { throw new RuntimeException('Cannot start HTTP server.'); }
try {
    stream_set_timeout($pipes[1], 15); $port = trim((string) fgets($pipes[1]));
    if (!ctype_digit($port)) { throw new RuntimeException('Missing port.'); }
    $path = new \Example\DelimitedSdk\PathParams\Items\BySpaces\ByTabs\ByPipes(...array_fill_keys(['spaces', 'tabs', 'pipes'], ['a/b', '%2F', 'ñ']));
    $headers = array_fill_keys(['XSpaces', 'XTabs', 'XPipes'], ['alpha', 'beta']);
    $form = new \Example\DelimitedSdk\DTOs\Form((object) ['name' => 'Ada']);
    $post = new \Example\DelimitedSdk\Params\Query\Items\BySpaces\ByTabs\ByPipes\Post(body: 'query body');
    $postHeaders = new \Example\DelimitedSdk\Headers\Items\BySpaces\ByTabs\ByPipes\Post(...$headers);
    $resource = \Example\DelimitedSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('http://127.0.0.1:' . $port))->resource(\Example\DelimitedSdk\Resources\Items\BySpaces\ByTabs::class);
    $resource->getByPipes($path, new \Example\DelimitedSdk\Params\Query\Items\BySpaces\ByTabs\ByPipes\Get(body: 'query body'),
        new \Example\DelimitedSdk\Headers\Items\BySpaces\ByTabs\ByPipes\Get(...$headers));
    $resource->postByPipes($path, $form, $post, $postHeaders);
    foreach (['spaces' => 'a b', 'tabs' => "a\tb", 'pipes' => 'a|b'] as $field => $value) {
        $path->$field = [$value];
        try { $resource->postByPipes($path, $form, $post, $postHeaders); throw new RuntimeException('Ambiguous path accepted.'); }
        catch (UnexpectedValueException) {}
        $path->$field = ['valid'];
    }
    foreach (['XSpaces' => 'a b', 'XTabs' => "a\tb", 'XPipes' => 'a|b'] as $field => $value) {
        $postHeaders->$field = [$value];
        try { $resource->postByPipes($path, $form, $post, $postHeaders); throw new RuntimeException('Ambiguous header accepted.'); }
        catch (UnexpectedValueException) {}
        $postHeaders->$field = ['valid'];
    }
} finally { foreach ($pipes as $pipe) { fclose($pipe); } proc_terminate($process); proc_close($process); }
echo 'PUBLISHED_DELIMITED_PARAMETER_SDK_HTTP_OK', PHP_EOL;
