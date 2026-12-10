<?php

declare(strict_types=1);
require ($argv[1] ?? throw new RuntimeException('Missing SDK directory.')).'/vendor/autoload.php';
require_once __DIR__ . '/Support/Cfg.php'; // the SDK runs on its own vendor tree, which has no test autoloader
if (\Composer\InstalledVersions::isInstalled('sdk-generator/sdk-generator') || (getenv('SDK_RUNTIME_REF') === false && str_contains((string) \Composer\InstalledVersions::getPrettyVersion('sdk-generator/sdk-runtime'), 'dev'))) {
    throw new RuntimeException('SDK must be independent and stable.');
}
$http = empty($argv[2]) ? new class () implements \Psr\Http\Client\ClientInterface {
    public int $calls = 0;
    public function sendRequest(\Psr\Http\Message\RequestInterface $r): \Psr\Http\Message\ResponseInterface
    {
        $prefix = $this->calls < 2 ? '.x%2Fy' : '.';
        ++$this->calls;
        if ((string)$r->getUri() !== 'https://api.example.test/v1/items/'.$prefix.'/;ids=a%2Cb;ids=%C3%B1/.active=false.code=a%2Fb.count=0?body=query%20body&ids=2&ids=3' || $r->getHeaderLine('X-Trace') !== 'trace' || ($r->getMethod() === 'POST' && (string)$r->getBody() !== '{"name":"body name"}')) {
            throw new RuntimeException('Path expansion changed the request.');
        }
        return new \GuzzleHttp\Psr7\Response(204);
    }
} : null;
$r = \Example\PathSdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make(empty($argv[2]) ? 'https://api.example.test/v1' : $argv[2], httpClient:$http))->resource(\Example\PathSdk\Resources\Items\ByCode\ByIds::class);
$p = new \Example\PathSdk\PathParams\Items\ByCode\ByIds\BySelector(code: 'x/y', ids: ['a,b','ñ'], selector: new \Example\PathSdk\DTOs\Selector((object)['active' => false,'code' => 'a/b','count' => 0]));
$get = new \Example\PathSdk\Params\Query\Items\ByCode\ByIds\BySelector\Get(body: 'query body', ids: [2,3]);
$getHeaders = new \Example\PathSdk\Headers\Items\ByCode\ByIds\BySelector\Get(XTrace: 'trace');
$form = new \Example\PathSdk\DTOs\Form((object)['name' => 'body name']);
$post = new \Example\PathSdk\Params\Query\Items\ByCode\ByIds\BySelector\Post(body: 'query body', ids: [2,3]);
$postHeaders = new \Example\PathSdk\Headers\Items\ByCode\ByIds\BySelector\Post(XTrace: 'trace');
foreach (['x/y',''] as $code) {
    $p->code = $code;
    $r->getBySelector($p, $get, $getHeaders);
    $r->postBySelector($p, $form, $post, $postHeaders);
}
if ($http !== null && $http->calls !== 4) {
    throw new RuntimeException('Invalid mutation reached HTTP.');
}
echo 'PUBLISHED_PATH_STYLE_SDK_OK',PHP_EOL;
