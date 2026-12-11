<?php
declare(strict_types=1);
$openapi = $argv[1] ?? throw new RuntimeException('Missing OpenAPI SDK.');
$swagger = $argv[2] ?? throw new RuntimeException('Missing Swagger SDK.');
require $openapi . '/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
require $swagger . '/vendor/autoload.php';
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator')
    || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('Form SDKs must run independently with stable runtime.');
}
$process = proc_open([PHP_BINARY, $openapi . '/vendor/sdk-generator/sdk-runtime/tests/form-block-http-server.php'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) { throw new RuntimeException('Cannot start HTTP server.'); }
try {
    stream_set_timeout($pipes[1], 15); $port = trim((string) fgets($pipes[1]));
    if (!ctype_digit($port)) { throw new RuntimeException('Missing port.'); }
    $url = 'http://127.0.0.1:' . $port;
    $client = \Example\FormBlockSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make($url));
    $form = new \Example\FormBlockSdk\DTOs\Form((object) [
        'body' => 'form body', 'space' => ['one', 'two'], 'pipe' => ['a/b', '%2F'], 'filter' => (object) ['code' => 'a/b', 'flag' => false],
        'expanded' => (object) ['city' => 'Madrid', 'zip' => 0], 'deep' => (object) ['name' => 'niño']]);
    $formArguments = [new \Example\FormBlockSdk\Params\Query\Form\Post(body: 'query body'), new \Example\FormBlockSdk\Headers\Form\Post(XTrace: 'trace')];
    $formResource = $client->resource(\Example\FormBlockSdk\Resources\Form::class);
    $formResource->post($form, ...$formArguments);
    $profile = (object) ['id' => 7, 'code' => 'a/b', 'nested' => (object) ['flag' => false]];
    $multipart = new \Example\FormBlockSdk\DTOs\Multipart((object) [
        'profile' => $profile, 'batch' => [$profile, $profile], 'asJson' => 'quoted', 'document' => "\x00\xfffile", 'count' => 0]);
    $multipartArguments = [new \Example\FormBlockSdk\Params\Query\Multipart\Post(body: 'query body'), new \Example\FormBlockSdk\Headers\Multipart\Post(XTrace: 'trace')];
    $multipartResource = $client->resource(\Example\FormBlockSdk\Resources\Multipart::class);
    $multipartResource->post($multipart, ...$multipartArguments);
    $swaggerForm = new \Example\SwaggerFormBlockSdk\Bodies\Form\Swagger\Post((object) [
        'csv' => new \TypedArray\IntegerArray([1, 2]),
        'multi' => new \TypedArray\StringArray(['x', 'y']),
        'ssv' => new \TypedArray\StringArray(['one', 'two']),
        'tsv' => new \TypedArray\StringArray(['one', 'two']),
        'pipes' => new \TypedArray\StringArray(['a/b', '%2F'])]);
    $swaggerArguments = [new \Example\SwaggerFormBlockSdk\Params\Query\Swagger\Post(body: 'query body'), new \Example\SwaggerFormBlockSdk\Headers\Swagger\Post(XTrace: 'trace')];
    $swaggerResource = \Example\SwaggerFormBlockSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make($url))->resource(\Example\SwaggerFormBlockSdk\Resources\Swagger::class);
    $swaggerResource->post($swaggerForm, ...$swaggerArguments);
    try { $form->filter->code = ''; $formResource->post($form, ...$formArguments); throw new RuntimeException('Invalid form mutation reached HTTP.'); } catch (UnexpectedValueException) {}
    try { $multipart->batch[0]->code = ''; $multipartResource->post($multipart, ...$multipartArguments); throw new RuntimeException('Invalid JSON part mutation reached HTTP.'); } catch (UnexpectedValueException) {}
    $swaggerForm->tsv[] = "a\tb";
    try { $swaggerResource->post($swaggerForm, ...$swaggerArguments); throw new RuntimeException('Ambiguous form mutation reached HTTP.'); } catch (UnexpectedValueException) {}
} finally { foreach ($pipes as $pipe) { fclose($pipe); } proc_terminate($process); proc_close($process); }
echo 'PUBLISHED_FORM_BLOCK_SDK_HTTP_OK', PHP_EOL;
