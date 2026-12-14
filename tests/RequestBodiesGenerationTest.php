<?php
declare(strict_types=1);
namespace SDKGenerator\Generator\Tests;
use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class RequestBodiesGenerationTest extends TestCase {
    /** @var array<string, string> */
    private static array $defaults;

    private static function document(): array
    {
        $document = json_decode(file_get_contents(__DIR__ . '/fixtures/request-bodies-openapi31.json'), true, 512, JSON_THROW_ON_ERROR);
        $user = ['$ref' => '#/components/schemas/User'];
        $inline = ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]];
        $document['components']['schemas']['Ids'] = ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'integer']];
        foreach ([
            'write' => $user,
            'draft' => $user,
            'inline' => $inline,
            'nullable' => ['type' => ['object', 'null']] + $inline,
            'guarded' => ['minProperties' => 1] + $inline,
            'guests' => ['type' => 'array', 'items' => $user, 'uniqueItems' => true],
            'counts' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'integer', 'minimum' => 1]],
            'shared' => ['$ref' => '#/components/schemas/Ids'],
            'fixed' => ['type' => 'array', 'items' => ['type' => 'integer', 'const' => 7]],
            'bounded' => ['type' => 'array', 'items' => ['type' => 'integer', 'format' => 'int32']],
            'limits' => ['type' => 'array', 'items' => ['type' => ['integer', 'null'], 'format' => 'int32']],
            'mail' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email']],
        ] as $path => $schema) {
            $media = $path === 'write' ? 'application/vnd.example+json' : 'application/json';
            $document['paths']['/' . $path]['post'] = [
                'operationId' => 'post' . ucfirst($path),
                'requestBody' => ['required' => $path !== 'draft', 'content' => [$media => ['schema' => $schema]]],
                'responses' => ['204' => ['description' => 'Accepted']],
            ];
        }
        $shared = &$document['paths']['/shared'];
        $shared['get'] = [
            'operationId' => 'getShared',
            'responses' => ['200' => ['description' => 'IDs', 'content' => $shared['post']['requestBody']['content']]],
        ];
        return $document;
    }

    private static function files(array $document, bool $validateFormats = false): array
    {
        return (new PhpExecutableEmitter('Example\\BodySdk', 'example/body'))->emit(
            (new SpecificationNormalizer($validateFormats))->fromJson(json_encode($document, JSON_THROW_ON_ERROR), strict: true));
    }
    public static function setUpBeforeClass(): void {
        $document = self::document();
        self::$defaults = self::files($document);
        $files = self::files($document, validateFormats: true);
        foreach (['src/Client.php', 'src/Configuration.php', 'src/RequestBodiesAPISDK.php'] as $path) { eval(substr($files[$path], 5)); unset($files[$path]); }
        foreach ($files as $path => $source) { if (str_ends_with($path, '.php')) { eval(substr($source, 5)); } }
    }
    private function setupClient(): array {
        $http = new class implements \Psr\Http\Client\ClientInterface {
            public array $calls = [];
            public function sendRequest(\Psr\Http\Message\RequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                $this->calls[] = $request;
                return $request->getMethod() === 'GET'
                    ? new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], '[]')
                    : new \GuzzleHttp\Psr7\Response(204);
            }
        };
        return [\Example\BodySdk\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://example.test', httpClient: $http)), $http];
    }

    private static function assertRejected(object $resource, mixed $body, string $rule): void
    {
        try {
            $resource->post($body);
            self::fail("A body violating $rule reached HTTP.");
        } catch (\UnexpectedValueException $error) {
            self::assertStringContainsString($rule, $error->getMessage());
        }
    }

    public function testJsonYamlAndNamedArraysReuseExistingCollectionTypes(): void {
        $files = self::$defaults;
        self::assertSame($files, (new PhpExecutableEmitter('Example\\BodySdk', 'example/body'))->emit((new SpecificationNormalizer())->fromYaml(Yaml::dump(self::document(), 40), strict: true)));
        foreach (['Users', 'UsersAlias', 'Text', 'TextAlias', 'Choice', 'Anything', 'Impossible', 'LooseList'] as $name) { self::assertArrayNotHasKey('src/DTOs/' . $name . '.php', $files); }
        self::assertStringContainsString('public function post(mixed $body = \\SDKGenerator\\Runtime\\Omitted::Value)', $files['src/Resources/NeverResource.php'] ?? '');
    }
    public function testOnlyRequiredNonNullableDtosWithoutRootRulesOmitBodyMetadata(): void
    {
        $files = self::$defaults;
        foreach (['Write', 'Inline'] as $name) {
            self::assertStringNotContainsString("'requestBody' =>", $files["src/Resources/$name.php"]);
        }
        foreach (['Draft', 'Nullable', 'Guarded', 'Map', 'Loose', 'Scalar', 'ListResource', 'Open'] as $name) {
            self::assertStringContainsString("'requestBody' =>", $files["src/Resources/$name.php"], $name);
        }
        self::assertStringContainsString('post(\Example\BodySdk\DTOs\User $body)', $files['src/Resources/Write.php']);
        self::assertStringContainsString("'nullable' => true", $files['src/Resources/Nullable.php']);

        [$client, $http] = $this->setupClient();
        $client->resource(\Example\BodySdk\Resources\Write::class)->post(new \Example\BodySdk\DTOs\User((object) ['name' => 'Ada', 'readOnlyId' => 7]));
        $client->resource(\Example\BodySdk\Resources\Draft::class)->post();
        $client->resource(\Example\BodySdk\Resources\Nullable::class)->post(null);
        self::assertSame('application/vnd.example+json', $http->calls[0]->getHeaderLine('Content-Type'));
        self::assertSame('{"name":"Ada"}', (string) $http->calls[0]->getBody());
        self::assertFalse($http->calls[1]->hasHeader('Content-Type'));
        self::assertSame('null', (string) $http->calls[2]->getBody());
    }

    public function testRequiredBodyCanBeNullableAtTheOpenApi30Reference(): void
    {
        $reference = ['$ref' => '#/components/schemas/User', 'nullable' => true];
        $files = self::files([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Nullable API', 'version' => '1'],
            'components' => ['schemas' => [
                'User' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
            ]],
            'paths' => ['/profile' => ['post' => [
                'operationId' => 'postProfile',
                'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $reference]]],
                'responses' => ['204' => ['description' => 'Accepted']],
            ]]],
        ]);
        $resource = $files['src/Resources/Profile.php'];
        self::assertStringContainsString('public function post(?\Example\BodySdk\DTOs\User $body)', $resource);
        self::assertStringContainsString("'requestBody' =>", $resource);
        self::assertStringContainsString("'nullable' => true", $resource);
        self::assertStringContainsString("'required' => true", $resource);
    }

    public function testRootListsValidateItemRulesBeforeSending(): void
    {
        self::assertStringContainsString("'format' => 'int32'", self::$defaults['src/Resources/Bounded.php']);
        self::assertStringNotContainsString("'format' => 'email'", self::$defaults['src/Resources/Mail.php']);
        [$client, $http] = $this->setupClient();
        foreach ([
            [\Example\BodySdk\Resources\Fixed::class, new \TypedArray\IntegerArray([7]), 8, 'const'],
            [\Example\BodySdk\Resources\Bounded::class, new \TypedArray\IntegerArray([2147483647]), 2147483648, 'int32'],
            [\Example\BodySdk\Resources\Mail::class, new \TypedArray\StringArray(['ada@example.test']), 'invalid', 'email'],
        ] as [$resource, $items, $invalid, $rule]) {
            $endpoint = $client->resource($resource);
            $endpoint->post($items);
            $items[] = $invalid;
            self::assertRejected($endpoint, $items, $rule);
        }
        self::assertSame(['[7]', '[2147483647]', '["ada@example.test"]'], array_map(static fn ($r) => (string) $r->getBody(), $http->calls));
    }

    public function testNullableItemsKeepTheirFormatAndDoNotMakeTheBodyNullable(): void
    {
        $operation = (new \ReflectionClass(\Example\BodySdk\Resources\Limits::class))->getConstant('POST');
        $body = $operation['requestBody'];
        self::assertFalse($body['nullable']);
        self::assertTrue($body['rules']['items']['nullable']);
        self::assertSame('int32', $body['rules']['items']['rules']['format']);
    }

    public function testAListSharedWithATrustedResponseStillChecksRequestBounds(): void
    {
        [$client, $http] = $this->setupClient();
        $shared = $client->resource(\Example\BodySdk\Resources\Shared::class);
        $answer = $shared->get();
        self::assertSame([], $answer->toArray());
        self::assertNotInstanceOf(\TypedArray\IntegerArray::class, $answer);
        $shared->post(new \TypedArray\IntegerArray([1]));
        self::assertRejected($shared, new \TypedArray\IntegerArray($answer->toArray()), 'minItems');
        self::assertCount(2, $http->calls);
    }

    public function testTypedItemsValidateMutationsAndTheOperationOwnsItsMinimumSize(): void
    {
        $operation = self::$defaults['src/Resources/Counts.php'];
        $collection = self::$defaults['src/Collections/IntegerMinimum1Array.php'];
        self::assertStringContainsString("'minItems' => 1", $operation);
        self::assertStringNotContainsString("'minItems' =>", $collection);
        self::assertStringContainsString("'minimum' => 1", $collection);
        self::assertStringNotContainsString("'minimum' =>", $operation);

        [$client, $http] = $this->setupClient();
        $counts = $client->resource(\Example\BodySdk\Resources\Counts::class);
        $items = new \Example\BodySdk\Collections\IntegerMinimum1Array([1]);
        try {
            $items[] = 0;
            self::fail('An out-of-range value was appended.');
        } catch (\TypedArray\RuleViolation $error) {
            self::assertStringContainsString('minimum', $error->getMessage());
        }
        $counts->post($items);
        self::assertSame('[1]', (string) $http->calls[0]->getBody());
        unset($items[0]);
        self::assertRejected($counts, $items, 'minItems');
        self::assertCount(1, $http->calls);
    }

    public function testOperationChecksUniquenessOfSerializedObjectsAndSizeOfNativeLists(): void
    {
        [$client, $http] = $this->setupClient();
        $ada = new \Example\BodySdk\DTOs\User((object) ['name' => 'Ada', 'readOnlyId' => 1]);
        $other = new \Example\BodySdk\DTOs\User((object) ['name' => 'Ada', 'readOnlyId' => 2]);
        $guests = $client->resource(\Example\BodySdk\Resources\Guests::class);
        $guests->post(new \Example\BodySdk\Collections\UserArray([$ada]));
        // Different read-only IDs disappear from the request, leaving two identical objects.
        self::assertRejected($guests, new \Example\BodySdk\Collections\UserArray([$ada, $other]), 'uniqueItems');
        self::assertRejected($client->resource(\Example\BodySdk\Resources\Loose::class), [], 'minItems');
        self::assertCount(1, $http->calls);
    }

    public function testPrimitiveBodiesAndOptionalPresenceAcrossInstanceAndFacade(): void {
        [$client, $http] = $this->setupClient();
        $optional = $client->resource(\Example\BodySdk\Resources\Optional::class);
        $optional->post(); $optional->post(null); $optional->post(0); $optional->post('text');
        self::assertSame(['', 'null', '0', '"text"'], array_map(static fn ($r) => (string) $r->getBody(), $http->calls));
        self::assertFalse($http->calls[0]->hasHeader('Content-Type'));
        self::assertSame('application/json', $http->calls[1]->getHeaderLine('Content-Type'));
        $configuration = new \Example\BodySdk\Configuration(); $configuration->baseUrl = 'https://example.test'; $configuration->httpClient = $http;
        \Example\BodySdk\Client::configure($configuration);
        \Example\BodySdk\Optional::post(); \Example\BodySdk\Optional::post(null);
        self::assertFalse($http->calls[4]->hasHeader('Content-Type')); self::assertSame('null', (string) $http->calls[5]->getBody());
        $client->resource(\Example\BodySdk\Resources\NullResource::class)->post(null);
        $client->resource(\Example\BodySdk\Resources\Scalar::class)->post('valid');
        foreach (['minLength' => 'x', 'minimum' => -1] as $rule => $invalid) {
            self::assertRejected($optional, $invalid, $rule);
        }
        self::assertCount(8, $http->calls);
        $never = $client->resource(\Example\BodySdk\Resources\NeverResource::class);
        $never->post();
        self::assertRejected($never, null, 'Validation');
        self::assertCount(9, $http->calls);
    }
    public function testSwaggerAndOpenApi30NativeBodiesUseTheSameRuntimeContract(): void {
        $operation = ['operationId' => 'postNumber', 'responses' => ['204' => ['description' => 'Accepted']]];
        $schema = ['type' => 'integer', 'minimum' => 0];
        foreach (['3.0.3', '2.0'] as $version) {
            $document = ['info' => ['title' => 'Legacy Body API', 'version' => '1'], 'paths' => ['/number' => ['post' => $operation]]];
            if ($version === '2.0') {
                $document['swagger'] = $version; $document['host'] = 'example.test'; $document['schemes'] = ['https']; $document['consumes'] = ['application/json'];
                $document['paths']['/number']['post']['parameters'] = [['name' => 'body', 'in' => 'body', 'required' => true, 'schema' => $schema]];
            } else {
                $document['openapi'] = $version;
                $document['paths']['/number']['post']['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $schema]]];
            }
            $files = self::files($document);
            self::assertStringContainsString('public function post(int $body)', $files['src/Resources/Number.php']);
            self::assertStringContainsString("'minimum' => 0", $files['src/Resources/Number.php']);
            self::assertSame($files, (new PhpExecutableEmitter('Example\\BodySdk', 'example/body'))->emit((new SpecificationNormalizer())->fromYaml(Yaml::dump($document, 40), strict: true)));
        }
    }
    public function testListMapQueryHeaderAndMutations(): void {
        [$client, $http] = $this->setupClient();
        $users = new \Example\BodySdk\Collections\UserArray([new \Example\BodySdk\DTOs\User((object) ['name' => 'Alice', 'readOnlyId' => 7])]);
        self::assertStringContainsString("'minItems' => 1", self::$defaults['src/Resources/ListResource.php']);
        self::assertStringNotContainsString("'minItems' =>", self::$defaults['src/Collections/UserArray.php']);
        $list = $client->resource(\Example\BodySdk\Resources\ListResource::class);
        $list->postById(7, $users, new \Example\BodySdk\Params\Query\ListResource\ById\Post(body: 'separate'), new \Example\BodySdk\Headers\ListResource\ById\Post(XTest: 'header'));
        self::assertSame('https://example.test/list/7?body=separate', (string) $http->calls[0]->getUri());
        self::assertSame('header', $http->calls[0]->getHeaderLine('X-Test'));
        self::assertSame('[{"name":"Alice"}]', (string) $http->calls[0]->getBody());
        try { $users[0]->name = 'x'; self::fail('Nested body mutation reached HTTP.'); } catch (\UnexpectedValueException) { self::assertCount(1, $http->calls); }
        $client->resource(\Example\BodySdk\Resources\Loose::class)->post([1, 'x', null]);
        self::assertSame('[1,"x",null]', (string) $http->calls[1]->getBody());
        $scores = new \Example\BodySdk\DTOs\Scores((object) ['one' => 1]);
        $map = $client->resource(\Example\BodySdk\Resources\Map::class); $map->post($scores);
        self::assertSame('{"one":1}', (string) $http->calls[2]->getBody());
        try { $scores['one'] = -1; $map->post($scores); self::fail('Map body mutation reached HTTP.'); } catch (\UnexpectedValueException) { self::assertCount(3, $http->calls); }
    }
}
