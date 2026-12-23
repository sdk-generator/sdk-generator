<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use Example\{Aliases, Inputs, Status};
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\{ApiException, Connector};
use SDKRuntime\Models\ValidationException;
use SDKRuntime\Request\Headers;

final class CompiledOperationsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (['Inputs' => 'separate-inputs', 'Status' => 'response-selection', 'Aliases' => 'schema-aliases'] as $name => $fixture) {
            $contract = (new Source())->read(__DIR__ . "/fixtures/$fixture-openapi31.json");
            FixtureClient::load($contract, "Example\\$name");
        }
    }

    public function testSeparateInputsAndAbsentVersusExplicitNull(): void
    {
        $http = new FixtureClient(new Response(204), new Response(204), new Response(204));
        Inputs\InputsSDK::connect(new Connector('https://example.test', http_errors: true,
            headers: new Headers(['On-Behalf-Of' => 'alice']), transport: $http));
        $query = new Inputs\Query\WriteThingQuery();
        $query->tags = new Inputs\Collections\Strings(['one', 'two']);
        $cookies = new Inputs\Cookies\SessionCookies(['session' => 'sid']);
        Inputs\Api\ThingsApi::postByQuery('a/b', query: $query, cookies: $cookies);
        Inputs\Api\ThingsApi::postByQuery('a/b', body: null);
        $customer = new Inputs\DTO\CreateCustomerBody();
        $customer->name = 'A & B';
        Inputs\Api\V1CustomersApi::post($customer);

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
        foreach ([200 => Status\DTO\Exact::class, 201 => ResponseInterface::class, 299 => Status\DTO\Range::class,
            204 => null, 400 => null, 404 => Status\DTO\Problem::class, 500 => Status\DTO\Fallback::class] as $status => $type) {
            $payload = match ($status) {
                201 => "\x00\xffbytes", 204, 400 => '', 500 => '{"city":"Madrid"}', default => '{"name":"example"}',
            };
            $mime = $status === 201 ? 'application/octet-stream' : 'application/json';
            $http = new FixtureClient(new Response($status, ['Content-Type' => $mime], $payload));
            $connection = new Connector('https://example.test', http_errors: true, transport: $http);
            $query = new Status\Query\BodyStatusQuery();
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
