<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Runtime\Transport\HttpResponse;
use SDKGenerator\Runtime\Transport\TransportInterface;

final class SeparateInputsTest extends TestCase
{
    private function files(): array
    {
        $contract = (new SpecificationNormalizer())->fromJson((string) file_get_contents(__DIR__ . '/fixtures/separate-inputs-openapi31.json'));
        return (new PhpExecutableEmitter('SeparateSdk', 'example/separate'))->emit($contract);
    }

    public function testOptionalNullableBodyTellsNullFromAbsence(): void
    {
        self::assertStringContainsString(
            'string|null|\\SDKGenerator\\Runtime\\Omitted $body = \\SDKGenerator\\Runtime\\Omitted::Value,',
            $this->files()['src/Resources/Things.php'],
        );
    }

    public function testSeparateInputsDescribeTheNewPublicApi(): void
    {
        $files = $this->files();
        self::assertArrayHasKey('src/Params/Query/V1/Customers/Get.php', $files);
        self::assertArrayHasKey('src/Headers/V3/Senders/Post.php', $files);
        self::assertArrayHasKey('src/DTOs/V3/Senders/Post.php', $files);
        self::assertArrayHasKey('src/DTOs/User.php', $files);
        self::assertArrayNotHasKey('src/DTOs/V1/Users/Post.php', $files);
        self::assertStringContainsString('\\SeparateSdk\\DTOs\\User $body', $files['src/Resources/V1/Users.php']);
        self::assertStringContainsString('extends \\SDKGenerator\\Runtime\\FormBody', $files['src/Bodies/Form/V1/Customers/Post.php']);
        self::assertStringContainsString('Omitted::Value', $files['src/Headers/V3/Senders/Post.php']);
        self::assertStringContainsString('body: $body, headers: $headers', $files['src/Resources/V3/Senders.php']);
        self::assertSame('^3.0.0', json_decode($files['composer.json'], true)['require']['sdk-generator/sdk-runtime']);
    }

    public function testOnlyParameterGroupsWithoutWireAliasesSkipWireLookup(): void
    {
        $parameter = static fn (string $location, string $name): array => [
            'in' => $location, 'name' => $name, 'required' => $location === 'path', 'schema' => ['type' => 'string'],
        ];
        $plain = [$parameter('query', 'limit'), $parameter('header', 'accept'), $parameter('cookie', 'session')];
        $aliases = [$parameter('query', 'page-size'), $parameter('header', 'x-trace'), $parameter('cookie', 'session-id')];
        $responses = ['204' => ['description' => 'No content']];
        $document = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Parameter Names', 'version' => '1.0'],
            'servers' => [['url' => 'https://example.test']],
            'paths' => [
                '/items/{account}/{id}' => [
                    'parameters' => [$parameter('path', 'account'), $parameter('path', 'id')],
                    'get' => ['parameters' => $plain, 'responses' => $responses],
                    'post' => ['parameters' => [...$plain, ...$aliases], 'responses' => $responses],
                ],
            ],
        ];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
        $files = (new PhpExecutableEmitter('ParameterNamesSdk', 'example/parameter-names'))->emit($contract);

        foreach (['Params/Query', 'Headers', 'Params/Cookie'] as $folder) {
            $base = "src/$folder/Items/ByAccount/ById";
            self::assertStringContainsString('protected const bool USES_WIRE_ATTRIBUTES = false;', $files["$base/Get.php"]);
            self::assertStringContainsString('#[\\SDKGenerator\\Runtime\\Wire(', $files["$base/Post.php"]);
            self::assertStringNotContainsString('USES_WIRE_ATTRIBUTES', $files["$base/Post.php"]);
        }
        self::assertStringNotContainsString('USES_WIRE_ATTRIBUTES', $files['src/PathParams/Items/ByAccount/ById.php']);
    }

    public function testEmptyObjectsUseNativeTypesAcrossTheContract(): void
    {
        $empty = ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
        $emptyRef = ['$ref' => '#/components/schemas/EmptyObject'];
        $request = static fn (array $schema, bool $required = false, string $media = 'application/x-www-form-urlencoded'): array => [
            'requestBody' => ['required' => $required, 'content' => [$media => ['schema' => $schema]]],
            'responses' => ['204' => ['description' => 'No content']],
        ];
        $json = static fn (array $schema): array => ['description' => 'JSON', 'content' => ['application/json' => ['schema' => $schema]]];
        $path = ['in' => 'path', 'name' => 'id', 'required' => true, 'schema' => ['type' => 'string']];
        $query = ['in' => 'query', 'name' => 'search', 'schema' => ['type' => 'string']];
        $filter = ['in' => 'query', 'name' => 'filter', 'content' => ['application/json' => ['schema' => $emptyRef]]];
        $header = ['in' => 'header', 'name' => 'X-Trace', 'schema' => ['type' => 'string']];
        $contract = (new SpecificationNormalizer())->fromJson(json_encode([
            'openapi' => '3.1.0', 'info' => ['title' => 'Empty Form API', 'version' => '1.0'],
            'servers' => [['url' => 'https://example.test']],
            'paths' => [
                '/widgets/{id}' => [
                    'parameters' => [$path],
                    'get' => $request($empty) + ['parameters' => [$query, $header]],
                    'delete' => $request($empty),
                ],
                '/jobs' => ['delete' => $request(array_replace($empty, ['properties' => ['reason' => ['type' => 'string']]]))],
                '/required' => ['post' => $request($empty, required: true) + ['parameters' => [$query]]],
                '/json' => ['post' => array_replace($request($empty, media: 'application/json'), [
                    'parameters' => [$filter],
                    'responses' => [
                        '200' => $json(['$ref' => '#/components/schemas/EmptyAllOf']),
                        '400' => $json($empty),
                    ],
                ])],
                '/implicit' => ['post' => $request(['type' => 'object', 'properties' => []])],
                '/referenced' => ['get' => $request($emptyRef)],
            ],
            'components' => ['schemas' => [
                'EmptyObject' => $empty,
                'EmptyAlias' => $emptyRef,
                'EmptyAllOf' => ['allOf' => [$emptyRef, $empty]],
                'Envelope' => ['type' => 'object', 'properties' => [
                    'inline' => $empty,
                    'alias' => ['$ref' => '#/components/schemas/EmptyAlias'],
                    'open' => ['type' => 'object', 'additionalProperties' => true],
                    'items' => ['type' => 'array', 'items' => $emptyRef],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR));
        $files = (new PhpExecutableEmitter('EmptyFormSdk', 'example/empty-forms'))->emit($contract);

        foreach (['Get', 'Delete'] as $verb) {
            self::assertArrayNotHasKey("src/Bodies/Form/Widgets/ById/$verb.php", $files);
        }
        foreach (['src/Widgets.php', 'src/Resources/Widgets.php'] as $file) {
            self::assertStringNotContainsString('$body', $files[$file]);
            self::assertStringNotContainsString('requestMediaType', $files[$file]);
        }
        self::assertArrayHasKey('src/Bodies/Form/Jobs/Delete.php', $files);
        self::assertArrayNotHasKey('src/Bodies/Form/Required/Post.php', $files);
        self::assertArrayNotHasKey('src/Bodies/Form/Implicit/Post.php', $files);
        self::assertArrayNotHasKey('src/DTOs/EmptyObject.php', $files);
        self::assertArrayNotHasKey('src/DTOs/EmptyAllOf.php', $files);
        self::assertArrayNotHasKey('src/DTOs/Envelope/InlineDTO.php', $files);
        self::assertStringContainsString('\stdClass $body', $files['src/Resources/Required.php']);
        self::assertStringContainsString('): \stdClass', $files['src/Resources/Json.php']);
        self::assertStringNotContainsString('$body', $files['src/Resources/Referenced.php']);

        $autoload = static function (string $class) use ($files): void {
            [$namespace, $relative] = array_pad(explode('\\', $class, 2), 2, '');
            $package = $namespace === 'EmptyFormSdk' ? $files : [];
            $path = 'src/' . str_replace('\\', '/', $relative) . '.php';
            if (isset($package[$path])) { eval(substr($package[$path], strlen('<?php'))); }
        };
        spl_autoload_register($autoload);
        try {
            $transport = new class implements TransportInterface {
                public array $calls = [];
                public int $status = 204;
                public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
                {
                    $this->calls[] = compact('method', 'url', 'headers', 'body');
                    return new HttpResponse($this->status, $this->status === 204 ? '' : '{}');
                }
            };
            $configuration = new \EmptyFormSdk\Configuration();
            $configuration->transport = $transport;
            \EmptyFormSdk\Client::configure($configuration);
            \EmptyFormSdk\Widgets::getById('a/b',
                query: new \EmptyFormSdk\Params\Query\Widgets\ById\Get(search: 'a b'),
                headers: new \EmptyFormSdk\Headers\Widgets\ById\Get(XTrace: 'trace-1'),
            );
            \EmptyFormSdk\Widgets::deleteById('a/b');
            \EmptyFormSdk\Jobs::delete(new \EmptyFormSdk\Bodies\Form\Jobs\Delete(reason: 'not needed'));
            \EmptyFormSdk\Required::post(new \stdClass());

            self::assertSame([
                ['method' => 'GET', 'url' => 'https://example.test/widgets/a%2Fb?search=a%20b', 'headers' => ['Accept' => 'application/json', 'X-Trace' => 'trace-1'], 'body' => null],
                ['method' => 'DELETE', 'url' => 'https://example.test/widgets/a%2Fb', 'headers' => ['Accept' => 'application/json'], 'body' => null],
            ], array_slice($transport->calls, 0, 2));
            self::assertSame('reason=not+needed', $transport->calls[2]['body']);
            self::assertSame('application/x-www-form-urlencoded', $transport->calls[2]['headers']['Content-Type']);
            self::assertSame('', $transport->calls[3]['body']);
            self::assertSame('application/x-www-form-urlencoded', $transport->calls[3]['headers']['Content-Type']);

            $value = new \stdClass();
            $envelope = new \EmptyFormSdk\DTOs\Envelope((object) [
                'inline' => $value, 'alias' => $value, 'open' => (object) ['key' => 'value'], 'items' => [$value],
            ]);
            self::assertEquals(
                (object) ['inline' => $value, 'alias' => $value, 'open' => (object) ['key' => 'value'], 'items' => [$value]],
                json_decode($envelope->toJsonForRequest(), flags: JSON_THROW_ON_ERROR),
            );

            $transport->status = 200;
            $reply = \EmptyFormSdk\Json::post($value, new \EmptyFormSdk\Params\Query\Json\Post(filter: $value));
            self::assertInstanceOf(\stdClass::class, $reply);
            self::assertSame('https://example.test/json?filter=%7B%7D', $transport->calls[4]['url']);
            self::assertSame('{}', $transport->calls[4]['body']);
            foreach ([
                static fn () => \EmptyFormSdk\Required::post((object) ['extra' => true]),
                static fn () => \EmptyFormSdk\Json::post((object) ['extra' => true]),
                static fn () => new \EmptyFormSdk\DTOs\Envelope((object) ['inline' => (object) ['extra' => true]]),
                static fn () => new \EmptyFormSdk\DTOs\Envelope((object) ['alias' => (object) ['extra' => true]]),
                static fn () => new \EmptyFormSdk\DTOs\Envelope((object) ['items' => [(object) ['extra' => true]]]),
            ] as $invalid) {
                try {
                    $invalid();
                    self::fail('A closed empty object accepted an extra member.');
                } catch (\UnexpectedValueException $error) {
                    self::assertNotSame('', $error->getMessage());
                }
            }
            self::assertCount(5, $transport->calls);
            $envelope->alias = clone $value;
            $envelope->alias->extra = true;
            try {
                $envelope->validateForRequest();
                self::fail('A closed empty object accepted an extra member added through mutation.');
            } catch (\UnexpectedValueException $error) {
                self::assertStringContainsString('maxProperties', $error->getMessage());
            }
            $transport->status = 400;
            try {
                \EmptyFormSdk\Json::post($value);
                self::fail('Expected an API error');
            } catch (\SDKGenerator\Runtime\ApiException $error) {
                self::assertInstanceOf(\stdClass::class, $error->payload);
            }
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

    public function testSeparateInputsSendQueryFormHeadersAndExplicitJsonNull(): void
    {
        $files = $this->files();
        $autoload = static function (string $class) use ($files): void {
            if (str_starts_with($class, 'SeparateSdk\\')) {
                $path = 'src/' . str_replace('\\', '/', substr($class, strlen('SeparateSdk\\'))) . '.php';
                if (isset($files[$path])) { eval(substr($files[$path], strlen('<?php'))); }
            }
        };
        spl_autoload_register($autoload);
        try {
            $transport = new class implements TransportInterface {
                public array $calls = [];
                public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
                {
                    $this->calls[] = compact('method', 'url', 'headers', 'body');
                    return new HttpResponse(204, '');
                }
            };
            $client = \SeparateSdk\Client::connect(Support\Cfg::make('https://example.test', transport: $transport));
            $query = new \SeparateSdk\Params\Query\V1\Customers\Get(email: 'a@b.com', limit: 20);
            self::assertSame(['email' => 'a@b.com', 'limit' => 20], $query->toArray());
            self::assertSame('email=a%40b.com&limit=20', (string) $query);
            self::assertSame([], (new \SeparateSdk\Params\Query\V1\Customers\Get())->toArray());
            self::assertSame(['email' => null], (new \SeparateSdk\Params\Query\V1\Customers\Get(email: null))->toArray());
            $client->resource(\SeparateSdk\Resources\V1\Customers::class)->get($query);
            $client->resource(\SeparateSdk\Resources\V1\Customers::class)->post(new \SeparateSdk\Bodies\Form\V1\Customers\Post(email: 'a@b.com', name: 'Ana'));
            $senders = $client->resource(\SeparateSdk\Resources\V3\Senders::class);
            $senders->post(headers: new \SeparateSdk\Headers\V3\Senders\Post(onBehalfOf: 'subuser1'));
            $senders->post(body: null);
            self::assertSame('https://example.test/v1/customers?email=a%40b.com&limit=20', $transport->calls[0]['url']);
            self::assertSame('email=a%40b.com&name=Ana', $transport->calls[1]['body']);
            self::assertSame('application/x-www-form-urlencoded', $transport->calls[1]['headers']['Content-Type']);
            self::assertSame('subuser1', $transport->calls[2]['headers']['on-behalf-of']);
            self::assertNull($transport->calls[2]['body']);
            self::assertSame('null', $transport->calls[3]['body']);
            self::assertSame('application/json', $transport->calls[3]['headers']['Content-Type']);
            $things = $client->resource(\SeparateSdk\Resources\Things::class);
            $things->postByQuery(
                identifier: 'abc',
                query: new \SeparateSdk\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']),
                headers: new \SeparateSdk\Headers\Things\ByQuery\Post(onBehalfOf: 'subuser2'),
                cookies: new \SeparateSdk\Params\Cookie\Things\ByQuery\Post(session: 'sid'),
            );
            self::assertSame('https://example.test/things/abc?tags=a&tags=b', $transport->calls[4]['url']);
            self::assertSame('session=sid', $transport->calls[4]['headers']['Cookie']);
            self::assertSame('tags=a&tags=b', (string) new \SeparateSdk\Params\Query\Things\ByQuery\Post(tags: ['a', 'b']));
            self::assertNull($transport->calls[4]['body']);
            try {
                $things->postByQuery(identifier: 'abc');
                self::fail('A required header object must be supplied.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Required header parameters are absent.', $exception->getMessage());
            }
            $unionFiles = array_filter($files, static fn (string $source): bool => str_contains($source, 'protected const array MAP'));
            self::assertCount(1, $unionFiles);
            $unionSource = reset($unionFiles);
            preg_match('/namespace ([^;]+);/', $unionSource, $namespace);
            preg_match('/final class (\w+) extends/', $unionSource, $name);
            $union = $namespace[1] . '\\' . $name[1];
            $card = $union::fromValue((object) ['object' => 'card']);
            self::assertInstanceOf(\SeparateSdk\DTOs\Card::class, $card->matchedVariants()[0]);
            self::assertCount(2, $union::fromValue((object) [])->matchedVariants());
            self::assertSame('cus_123', $union::fromValue('cus_123')->matchedVariants()[0]);
            $configuration = new \SeparateSdk\Configuration();
            $configuration->baseUrl = 'https://example.test';
            $configuration->transport = $transport;
            \SeparateSdk\SeparateSDK::configure($configuration);
            \SeparateSdk\V3\Senders::post(headers: new \SeparateSdk\Headers\V3\Senders\Post(onBehalfOf: 'static-subuser'));
            \SeparateSdk\V3\Senders::post(body: null);
            self::assertNull($transport->calls[5]['body']);
            self::assertSame('static-subuser', $transport->calls[5]['headers']['on-behalf-of']);
            self::assertSame('null', $transport->calls[6]['body']);
            $user = new \SeparateSdk\DTOs\User();
            $user->name = 'Ana';
            $user->email = 'a@b.com';
            \SeparateSdk\V1\Users::post($user);
            \SeparateSdk\V1\Users::post(
                $user,
                query: new \SeparateSdk\Params\Query\V1\Users\Post(notify: true),
                headers: new \SeparateSdk\Headers\V1\Users\Post(XRequestId: 'alta-001'),
            );
            self::assertJsonStringEqualsJsonString('{"name":"Ana","email":"a@b.com"}', $transport->calls[7]['body']);
            self::assertSame('https://example.test/v1/users', $transport->calls[7]['url']);
            self::assertSame('https://example.test/v1/users?notify=true', $transport->calls[8]['url']);
            self::assertSame('alta-001', $transport->calls[8]['headers']['X-Request-Id']);
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

    public function testGeneratedTypesOwnTheirContentEncodingInActualRequests(): void
    {
        $contract = (new SpecificationNormalizer())->fromJson((string) file_get_contents(__DIR__ . '/fixtures/parameter-content-openapi31.json'));
        $files = (new PhpExecutableEmitter('OwnedContentSdk', 'example/owned-content'))->emit($contract);
        $autoload = static function (string $class) use ($files): void {
            if (str_starts_with($class, 'OwnedContentSdk\\')) {
                $path = 'src/' . str_replace('\\', '/', substr($class, strlen('OwnedContentSdk\\'))) . '.php';
                if (isset($files[$path])) { eval(substr($files[$path], strlen('<?php'))); }
            }
        };
        spl_autoload_register($autoload);
        try {
            $transport = new class implements TransportInterface {
                public array $calls = [];
                public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
                {
                    $this->calls[] = compact('url', 'headers', 'body');
                    return new HttpResponse(204, '');
                }
            };
            $client = \OwnedContentSdk\Client::connect(Support\Cfg::make('https://example.test', transport: $transport,
                securityCredentials: new \SDKGenerator\Runtime\Security\SecurityCredentials(['Key' => 'auth-token'])));
            $path = new \OwnedContentSdk\PathParams\Items\BySelector\ByToken(selector: new \OwnedContentSdk\DTOs\Filter((object) ['code' => 'path/x', 'flag' => false]), token: 'a/b%');
            $body = new \OwnedContentSdk\DTOs\Payload((object) ['id' => 7, 'name' => 'query/x']);
            $query = new \OwnedContentSdk\Params\Query\Items\BySelector\ByToken\Get(active: false, body: $body, plain: '100% / ñ');
            $headers = new \OwnedContentSdk\Headers\Items\BySelector\ByToken\Get(
                XJSON: new \OwnedContentSdk\DTOs\Filter((object) ['code' => 'header/x', 'flag' => false]), XTrace: 'h,/=x');
            $cookies = new \OwnedContentSdk\Params\Cookie\Items\BySelector\ByToken\Get(session: 'a+/b==', theme: 'a/b');
            $client->resource(\OwnedContentSdk\Resources\Items\BySelector::class)->getByToken($path, $query, $headers, $cookies);
            self::assertSame('https://example.test/items/%7B%22code%22%3A%22path%5C%2Fx%22%2C%22flag%22%3Afalse%7D/a%2Fb%25?active=false&body=%7B%22name%22%3A%22query%5C%2Fx%22%7D&plain=100%25%20%2F%20%C3%B1', $transport->calls[0]['url']);
            self::assertSame('{"code":"header\/x","flag":false}', $transport->calls[0]['headers']['X-JSON']);
            self::assertSame('h,/=x', $transport->calls[0]['headers']['X-Trace']);
            self::assertSame('session=a+/b==; theme=a%2Fb; auth=auth-token', $transport->calls[0]['headers']['Cookie']);
            self::assertNull($transport->calls[0]['body']);
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

}
