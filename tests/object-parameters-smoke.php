<?php
declare(strict_types=1);
require ($argv[1] ?? throw new RuntimeException('Missing SDK directory.')) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator')
    || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('Object SDK must run independently with a stable runtime.');
}
$http = empty($argv[2]) ? new class implements \Psr\Http\Client\ClientInterface {
    public int $calls = 0;
    public function sendRequest(\Psr\Http\Message\RequestInterface $request): \Psr\Http\Message\ResponseInterface {
        ++$this->calls;
        if ((string) $request->getUri() !== 'https://api.example.test/v1/items/active,false,code,a%2Cb%2F%C3%B1,count,0?body=query%20body&filter=active,false,code,safe,count,0&tag=x%20y'
            || $request->getHeaderLine('X-Filter') !== 'active=false,code=safe,count=0'
            || ($request->getMethod() === 'POST' && ((string) $request->getBody() !== '{"name":"body name"}'
                || $request->getHeaderLine('Content-Type') !== 'application/json'))) { throw new RuntimeException('Object parameter bytes changed.'); }
        return new \GuzzleHttp\Psr7\Response(204);
    }
} : null;
$resource = \Example\ObjectSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make(empty($argv[2]) ? 'https://api.example.test/v1' : $argv[2], httpClient: $http))->resource(\Example\ObjectSdk\Resources\Items::class);
$path = new \Example\ObjectSdk\PathParams\Items\BySelector(selector: new \Example\ObjectSdk\DTOs\Selector((object) ['code' => 'a,b/ñ', 'active' => false, 'count' => 0, 'server-id' => 'hidden,field']));
$filter = static fn (): \Example\ObjectSdk\DTOs\Selector => new \Example\ObjectSdk\DTOs\Selector((object) ['code' => 'safe', 'active' => false, 'count' => 0, 'server-id' => 'hidden,field']);
$get = new \Example\ObjectSdk\Params\Query\Items\BySelector\Get(filter: $filter(), labels: new \Example\ObjectSdk\DTOs\Items\BySelector\Get\Query\QueryLabelsMap(['tag' => 'x y']), body: 'query body');
$getHeaders = new \Example\ObjectSdk\Headers\Items\BySelector\Get(XFilter: $filter());
$form = new \Example\ObjectSdk\DTOs\Form((object) ['name' => 'body name']);
$post = new \Example\ObjectSdk\Params\Query\Items\BySelector\Post(filter: $filter(), labels: new \Example\ObjectSdk\DTOs\Items\BySelector\Post\Query\QueryLabelsMap(['tag' => 'x y']), body: 'query body');
$postHeaders = new \Example\ObjectSdk\Headers\Items\BySelector\Post(XFilter: $filter());
for ($attempt = 0; $attempt < 2; ++$attempt) {
    $resource->getBySelector($path, $get, $getHeaders); $resource->postBySelector($path, $form, $post, $postHeaders);
}
$postHeaders->XFilter->code = 'a,b';
try { $resource->postBySelector($path, $form, $post, $postHeaders); throw new RuntimeException('Ambiguous header mutation accepted.'); }
catch (UnexpectedValueException) {}
$postHeaders->XFilter->code = 'safe';
try { $path->selector->code = ''; $resource->postBySelector($path, $form, $post, $postHeaders); throw new RuntimeException('Invalid nested path mutation accepted.'); }
catch (UnexpectedValueException) {}
$path->selector->code = 'valid'; $post->labels['body'] = 'collision';
try { $resource->postBySelector($path, $form, $post, $postHeaders); throw new RuntimeException('Expanded query collision accepted.'); }
catch (UnexpectedValueException) {}
if ($http !== null && $http->calls !== 4) { throw new RuntimeException('Invalid mutations reached HTTP.'); }
echo 'PUBLISHED_OBJECT_PARAMETER_SDK_OK', PHP_EOL;
