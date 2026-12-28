<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use Example\{Aliases, Inputs, Status};
use Example\Objects\Api\MetadataApi;
use Example\Objects\DTOs\Envelope;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use SDKGenerator\Generator\Compiler\{PhpFile, Source};
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\{ApiException, Connector};
use SDKRuntime\Models\ValidationException;
use SDKRuntime\Request\Headers;
use \ReflectionMethod;
use \stdClass;

final class CompiledOperationsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (['Inputs' => 'separate-inputs', 'Status' => 'response-selection', 'Aliases' => 'schema-aliases'] as $name => $fixture) {
            $contract = (new Source())->read(__DIR__ . "/fixtures/$fixture-openapi31.json");
            FixtureClient::load($contract, "Example\\$name");
        }
    }

    public function testImportsKeepLocalNamesAndLiteralValues(): void
    {
        $source = PhpFile::render('Example\DTO', 'Owner', <<<'PHP'
            final class Owner extends \SDKRuntime\Models\DTO
            {
                /** @var \Example\Kinds\Kind */
                public \Example\DTO\Required $field;
                #[\SDKRuntime\Attributes\Required, \SDKRuntime\Attributes\Wire('\stdClass')]
                public \stdClass $metadata;
            }
            PHP);
        self::assertStringContainsString('use \Example\Kinds\Kind;', $source);
        self::assertStringContainsString('use \SDKRuntime\Attributes\{Required as AttributesRequired, Wire};', $source);
        self::assertStringContainsString('public Required $field;', $source);
        self::assertStringContainsString("#[AttributesRequired, Wire('\stdClass')]", $source);
        self::assertStringContainsString('public stdClass $metadata;', $source);
    }

    public function testPlainObjectsUseTheOperationOrParentForValidation(): void
    {
        $closed = ['type' => 'object', 'additionalProperties' => false];
        $metadata = ['$ref' => '#/components/schemas/Metadata'];
        $write = static fn (array $schema, bool $required = true, string $mime = 'application/json'): array => [
            'requestBody' => ['required' => $required, 'content' => [$mime => ['schema' => $schema]]],
            'responses' => [204 => ['description' => 'ok']],
        ];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Objects', 'version' => '1'],
            'paths' => [
                '/metadata' => [
                    'patch' => $write($metadata),
                    'put' => $write(['type' => 'object', 'minProperties' => 2], false),
                    'delete' => $write($closed, false, 'application/x-www-form-urlencoded'),
                    'post' => $write($closed),
                ],
            ],
            'components' => ['schemas' => [
                'Metadata' => ['type' => 'object', 'minProperties' => 1],
                'Envelope' => ['type' => 'object', 'properties' => [
                    'metadata' => $metadata,
                    'limits' => ['type' => 'object', 'maxProperties' => 1],
                    'empty' => $closed,
                ]],
            ]],
        ]);
        $files = FixtureClient::load($contract, 'Example\Objects');
        self::assertSame(['src/DTOs/Envelope.php'], array_values(preg_grep('~^src/DTOs/~', array_keys($files))));
        $source = $files['src/Api/MetadataApi.php'];
        self::assertStringContainsString('use \stdClass;', $source);
        self::assertStringContainsString('stdClass $body', $source);
        self::assertSame(1, (new ReflectionMethod(MetadataApi::class, 'delete'))->getNumberOfParameters());

        $http = new FixtureClient(new Response(204), new Response(204), new Response(204), new Response(204));
        $connector = new Connector('https://example.test', http_errors: true, transport: $http);
        $one = (object) ['key' => null];
        foreach (['patch' => new stdClass(), 'put' => $one, 'post' => $one] as $method => $invalid) {
            try {
                MetadataApi::$method($invalid, connector: $connector);
                self::fail("Invalid body accepted by $method");
            } catch (ValidationException $e) {
                self::assertSame('body', $e->field);
                self::assertSame($method === 'post' ? 'additionalProperties' : 'minProperties', $e->rule);
            }
        }
        self::assertSame([], $http->requests);
        MetadataApi::patch($one, connector: $connector);
        MetadataApi::put(connector: $connector);
        MetadataApi::put((object) ['a' => 0, 'b' => false], connector: $connector);
        MetadataApi::post(new stdClass(), connector: $connector);
        self::assertSame(['{"key":null}', '', '{"a":0,"b":false}', '{}'],
            array_map(static fn ($r) => (string) $r->getBody(), $http->requests));

        $data = (object) ['metadata' => $one, 'limits' => $one, 'empty' => new stdClass()];
        $dto = Envelope::hydrate($data);
        self::assertEquals($data, $dto->payload());
        foreach (['metadata' => new stdClass(), 'limits' => (object) ['a' => 1, 'b' => 2], 'empty' => $one] as $key => $invalid) {
            $dto = Envelope::hydrate($data);
            $dto->$key = $invalid;
            try {
                $dto->payload();
                self::fail("Invalid $key accepted");
            } catch (ValidationException $e) {
                self::assertSame($key, $e->field);
                self::assertSame($key === 'metadata' ? 'minProperties' : 'maxProperties', $e->rule);
            }
        }
    }

    public function testSeparateInputsAndAbsentVersusExplicitNull(): void
    {
        $http = new FixtureClient(new Response(204), new Response(204), new Response(204));
        Inputs\InputsSDK::connect(new Connector('https://example.test', http_errors: true,
            headers: new Headers(['On-Behalf-Of' => 'alice']), transport: $http));
        $query = new Inputs\Query\Things\ByQuery\Post();
        $query->tags = new Inputs\Collections\Strings(['one', 'two']);
        $cookies = new Inputs\Cookies\Things\ByQuery\Post(['session' => 'sid']);
        Inputs\Api\ThingsApi::postByQuery('a/b', query: $query, cookies: $cookies);
        Inputs\Api\ThingsApi::postByQuery('a/b', body: null);
        $customer = new Inputs\DTOs\V1\Customers\Post();
        $customer->name = 'A & B';
        Inputs\Api\V1\CustomersApi::post($customer);

        [$first, $second, $third] = $http->requests;
        self::assertSame('https://example.test/things/a%2Fb?tags=one&tags=two', (string) $first->getUri());
        self::assertSame('alice', $first->getHeaderLine('on-behalf-of'));
        self::assertSame('session=sid', $first->getHeaderLine('Cookie'));
        self::assertSame('', (string) $first->getBody());
        self::assertSame('null', (string) $second->getBody());
        self::assertSame('application/json', $second->getHeaderLine('Content-Type'));
        self::assertSame('name=A+%26+B', (string) $third->getBody());
    }

    public function testMissingHeaderFailsBeforeTransport(): void
    {
        $http = new FixtureClient();
        $this->expectException(ValidationException::class);
        try {
            Inputs\Api\ThingsApi::postByQuery('a', connector: new Connector('https://example.test', http_errors: true, transport: $http));
        } finally {
            self::assertSame([], $http->requests);
        }
    }

    public function testExactRangeAndDefaultStatusDispatch(): void
    {
        foreach ([200 => Status\DTOs\Exact::class, 201 => ResponseInterface::class, 299 => Status\DTOs\Range::class,
            204 => null, 400 => null, 404 => Status\DTOs\Problem::class, 500 => Status\DTOs\Fallback::class] as $status => $type) {
            $payload = match ($status) {
                201 => "\x00\xffbytes", 204, 400 => '', 500 => '{"city":"Madrid"}', default => '{"name":"example"}',
            };
            $mime = $status === 201 ? 'application/octet-stream' : 'application/json';
            $http = new FixtureClient(new Response($status, ['Content-Type' => $mime], $payload));
            $connection = new Connector('https://example.test', http_errors: true, transport: $http);
            $query = new Status\Query\Responses\Get();
            $query->status = $status;
            try {
                $value = Status\Api\ResponsesApi::get($query, connector: $connection);
                self::assertLessThan(400, $status);
                if ($status === 201) {
                    self::assertSame($payload, (string) $value->getBody());
                }
            } catch (ApiException $error) {
                self::assertGreaterThanOrEqual(400, $status);
                self::assertSame($status, $error->response->getStatusCode());
                $value = $error->error;
            }
            $type === null ? self::assertNull($value) : self::assertInstanceOf($type, $value);
        }
    }

    public function testEnumBodyUsesItsBackedValue(): void
    {
        $code = Aliases\Enums\StatusCode::cases()[0];
        $json = json_encode($code->value, JSON_THROW_ON_ERROR);
        $http = new FixtureClient(new Response(200, ['Content-Type' => 'application/json'], $json));
        $connector = new Connector('https://example.test', http_errors: true, transport: $http);
        self::assertSame($code, Aliases\Api\StatusApi::post($code, connector: $connector));
        self::assertSame($json, (string) $http->requests[0]->getBody());
    }

    public function testEachServerUsesItsOwnConnectorAndErrorPolicy(): void
    {
        $api = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Service', 'version' => '1'],
            'servers' => [['url' => 'https://a.test'], ['url' => 'https://b.test']],
            'paths' => ['/ping' => ['get' => ['operationId' => 'ping', 'responses' => [204 => ['description' => 'ok']]]]],
        ]);
        FixtureClient::load($api, 'Example\Servers');
        $http = new FixtureClient(new Response(204), new Response(204), new Response(204));
        $other = new Connector('https://b.test', http_errors: true, transport: $http);
        $bad = new Connector('https://wrong.test', transport: $http);
        \Example\Servers\ServersSDK::connect(new Connector('https://a.test', http_errors: true,
            transport: $http, servers: ['other' => $other, 'bad' => $bad]));
        \Example\Servers\Api\PingApi::get(server: 'other');
        \Example\Servers\Api\PingApi::get(connector: $other);
        \Example\Servers\Api\PingApi::get();
        $this->expectException(\InvalidArgumentException::class);
        try {
            \Example\Servers\Api\PingApi::get(server: 'bad');
        } finally {
            self::assertSame(['b.test', 'b.test', 'a.test'], array_map(static fn ($r) => $r->getUri()->getHost(), $http->requests));
        }
    }
}
