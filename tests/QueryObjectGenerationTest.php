<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Diagnostics\DocumentInspector;
use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Runtime\Transport\HttpResponse;
use SDKGenerator\Runtime\Transport\TransportInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class DeepQueryTransport implements TransportInterface
{
    public array $calls = [];
    public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        return new HttpResponse(204, '');
    }
}

final class QueryObjectGenerationTest extends TestCase
{
    private static function document(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/fixtures/query-objects-openapi31.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function files(array $document): array
    {
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR), strict: true);
        return (new PhpExecutableEmitter('Example\\DeepQuery', 'example/deep-query'))->emit($contract);
    }

    public static function setUpBeforeClass(): void
    {
        foreach (self::files(self::document()) as $path => $source) {
            if (str_ends_with($path, '.php')) {
                eval(substr($source, strlen('<?php')));
            }
        }
    }

    /**
     * The query class of the verb, built from plain values: an object becomes the Filter model, `options` its map.
     *
     * @param array<string, mixed> $values
     */
    private static function query(array $values, string $verb = 'Get', string $namespace = 'Example\\DeepQuery'): object
    {
        foreach ($values as $name => $value) {
            if ($value instanceof \stdClass) {
                $values[$name] = $name === 'options'
                    ? new ($namespace . '\\DTOs\\Items\\' . $verb . '\\Query\\QueryOptionsMap')($value)
                    : new ($namespace . '\\DTOs\\Filter')($value);
            }
        }
        return new ($namespace . '\\Params\\Query\\Items\\' . $verb)(...$values);
    }

    public function testTypedObjectsWorkAcrossJsonYamlAndOpenApiVersions(): void
    {
        $document = self::document();
        $expected = self::files($document);
        self::assertStringContainsString('public ?\\Example\\DeepQuery\\DTOs\\Filter $filter;', $expected['src/Params/Query/Items/Get.php']);
        // The query of POST has its own `body` parameter, apart from the JSON body of the request.
        self::assertStringContainsString('public ?\\Example\\DeepQuery\\DTOs\\Filter $body;', $expected['src/Params/Query/Items/Post.php']);
        self::assertStringContainsString('\\Example\\DeepQuery\\DTOs\\Payload $body,', $expected['src/Resources/Items.php']);
        $contract = (new SpecificationNormalizer())->fromYaml(Yaml::dump($document, 40), strict: true);
        self::assertSame($expected, (new PhpExecutableEmitter('Example\\DeepQuery', 'example/deep-query'))->emit($contract));
        $document['openapi'] = '3.0.3';
        self::assertSame($expected, self::files($document));
    }

    public function testRequiredReferenceToNullableObjectPreservesNullability(): void
    {
        $document = self::document();
        $document['components']['schemas']['Filter']['type'] = ['object', 'null'];
        $document['paths']['/items']['get']['parameters'][0]['required'] = true;
        $contract = (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR), strict: true);
        foreach ((new PhpExecutableEmitter('Example\\NullableDeepQuery', 'example/nullable-query'))->emit($contract) as $path => $source) {
            if (str_ends_with($path, '.php')) {
                eval(substr($source, strlen('<?php')));
            }
        }
        $transport = new DeepQueryTransport();
        $client = \Example\NullableDeepQuery\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://api.example.test/v1', transport: $transport));
        self::assertTrue((new \ReflectionProperty(\Example\NullableDeepQuery\Params\Query\Items\Get::class, 'filter'))->getType()->allowsNull());
        // Null is no value on the wire, so a required parameter cannot be left out as null: the class refuses it before any call.
        try {
            $client->resource(\Example\NullableDeepQuery\Resources\Items::class)->get(self::query(['filter' => null], namespace: 'Example\\NullableDeepQuery'));
            self::fail('A required parameter was left out as null.');
        } catch (\UnexpectedValueException) {
            self::assertSame([], $transport->calls);
        }
    }

    public function testGetQueryBodyNameIsNotSentAsAJsonRequestBody(): void
    {
        $transport = new DeepQueryTransport();
        $client = \Example\DeepQuery\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://api.example.test/v1', transport: $transport));
        $params = self::query([
            'body' => (object) ['city-name' => 'Madrid'],
            'filter' => (object) ['city-name' => 'ñ &+', 'active' => false, 'state' => 'open', 'internal' => 'hidden', 'secret' => 'yes'],
            'options' => (object) ['sort' => 'a,b|c', '0' => 'zero'],
        ]);
        $client->resource(\Example\DeepQuery\Resources\Items::class)->get($params);
        self::assertSame('https://api.example.test/v1/items?body%5Bcity-name%5D=Madrid&filter%5Bactive%5D=false&filter%5Bcity-name%5D=%C3%B1%20%26%2B&filter%5Bsecret%5D=yes&filter%5Bstate%5D=open&options%5Bsort%5D=a%2Cb%7Cc&options%5B0%5D=zero', $transport->calls[0]['url']);
        self::assertNull($transport->calls[0]['body']);
        self::assertArrayNotHasKey('Content-Type', $transport->calls[0]['headers']);
    }

    public function testQueryBodyAndJsonBodyStaySeparateThroughStaticFacade(): void
    {
        $transport = new DeepQueryTransport();
        $configuration = new \Example\DeepQuery\Configuration();
        $configuration->baseUrl = 'https://api.example.test/v1';
        $configuration->transport = $transport;
        \Example\DeepQuery\Client::configure($configuration);
        \Example\DeepQuery\Items::post(new \Example\DeepQuery\DTOs\Payload((object) ['filter' => 'json-body']),
            self::query(['filter' => (object) ['city-name' => 'Madrid'], 'body' => (object) ['city-name' => 'Barcelona']], 'Post'),
            new \Example\DeepQuery\Headers\Items\Post(XTrace: 'trace-123'));
        self::assertSame('POST', $transport->calls[0]['method']);
        self::assertSame('https://api.example.test/v1/items?body%5Bcity-name%5D=Barcelona&filter%5Bcity-name%5D=Madrid', $transport->calls[0]['url']);
        self::assertSame('{"filter":"json-body"}', $transport->calls[0]['body']);
        self::assertSame('application/json', $transport->calls[0]['headers']['Content-Type']);
        self::assertSame('trace-123', $transport->calls[0]['headers']['X-Trace']);
    }

    public function testPsr18PreservesDeepBracketsAndPostJsonBytes(): void
    {
        $history = [];
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([new \GuzzleHttp\Psr7\Response(204)]));
        $stack->push(\GuzzleHttp\Middleware::history($history));
        $client = \Example\DeepQuery\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://api.example.test/v1', new \GuzzleHttp\Client(['handler' => $stack])));
        $client->resource(\Example\DeepQuery\Resources\Items::class)->post(new \Example\DeepQuery\DTOs\Payload((object) ['filter' => 'json']),
            self::query(['filter' => (object) ['city-name' => 'Madrid']], 'Post'));
        self::assertSame('https://api.example.test/v1/items?filter%5Bcity-name%5D=Madrid', (string) $history[0]['request']->getUri());
        self::assertSame('{"filter":"json"}', (string) $history[0]['request']->getBody());
    }

    public function testAbsentNullAndEmptyMapOmitQueryButEmptyStringValueIsExplicit(): void
    {
        $transport = new DeepQueryTransport();
        $client = \Example\DeepQuery\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://api.example.test/v1', transport: $transport));
        $resource = $client->resource(\Example\DeepQuery\Resources\Items::class);
        $resource->get(self::query(['filter' => null, 'options' => (object) []]));
        self::assertSame('https://api.example.test/v1/items', $transport->calls[0]['url']);
        $params = self::query(['filter' => (object) ['city-name' => 'Madrid', 'secret' => '']]);
        $resource->get($params);
        self::assertStringEndsWith('&filter%5Bsecret%5D=', $transport->calls[1]['url']);
    }

    public function testInvalidEnumsRulesUnknownFieldsAndMapMutationsFailBeforeHttp(): void
    {
        $transport = new DeepQueryTransport();
        $client = \Example\DeepQuery\Client::connect(\SDKGenerator\Generator\Tests\Support\Cfg::make('https://api.example.test/v1', transport: $transport));
        foreach ([['filter' => (object) []], ['filter' => (object) ['city-name' => '']],
            ['filter' => (object) ['city-name' => 'Madrid', 'state' => 'unknown']],
            ['filter' => (object) ['city-name' => 'Madrid', 'unknown' => 'x']],
            ['filter' => (object) ['city-name' => 'Madrid', 'active' => null]]] as $data) {
            try {
                $client->resource(\Example\DeepQuery\Resources\Items::class)->get(self::query($data));
                self::fail('Invalid filter accepted.');
            } catch (\UnexpectedValueException|\InvalidArgumentException|\ValueError) {
                self::assertSame([], $transport->calls);
            }
        }
        $params = self::query(['filter' => (object) ['city-name' => 'Madrid']]);
        try {
            $params->filter->limit = 0;
            $client->resource(\Example\DeepQuery\Resources\Items::class)->get($params);
            self::fail('Invalid object mutation accepted.');
        } catch (\UnexpectedValueException) {
            self::assertSame([], $transport->calls);
        }
        foreach ([(object) ['sort' => ''], (object) ['a[b]' => 'x']] as $options) {
            try {
                $params = self::query(['options' => $options]);
                $client->resource(\Example\DeepQuery\Resources\Items::class)->get($params);
                self::fail('Invalid query map accepted.');
            } catch (\UnexpectedValueException) {
                self::assertSame([], $transport->calls);
            }
        }
    }

    public function testUndefinedDeepObjectSchemasStylesAndNamesAreRejected(): void
    {
        foreach ([['explode' => false], ['explode' => null], ['in' => 'header'], ['style' => 'simple'], ['name' => 'filter[x]'],
            ['schema' => ['type' => 'object', 'additionalProperties' => true]]] as $changes) {
            $document = self::document();
            $document['paths']['/items']['get']['parameters'][0] = array_replace($document['paths']['/items']['get']['parameters'][0], $changes);
            self::assertFalse((new DocumentInspector())->inspect(json_encode($document, JSON_THROW_ON_ERROR))['strictlyAccepted']);
        }
    }

    public function testReusableParameterAndInlineObjectRetainTypedSerialization(): void
    {
        $document = self::document();
        $document['components']['parameters']['Filter'] = $document['paths']['/items']['get']['parameters'][0];
        $document['paths']['/items']['get']['parameters'][0] = ['$ref' => '#/components/parameters/Filter'];
        self::assertSame(self::files(self::document()), self::files($document));
        $document = self::document();
        $document['paths']['/items']['get']['parameters'][0]['schema'] = $document['components']['schemas']['Filter'];
        $files = self::files($document);
        self::assertStringContainsString("'deepObject'", $files['src/Params/Query/Items/Get.php']);
        self::assertGreaterThan(0, count(array_filter(array_keys($files), static fn ($path): bool => str_contains($path, '/Query/'))));
    }
}
