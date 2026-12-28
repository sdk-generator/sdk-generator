<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\Connector;

/** One status that offers JSON, text and binary is decoded by the media type the server answers with. */
final class RepresentationAlternativesGenerationTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function document(?array $content = null): array
    {
        $document = json_decode((string) file_get_contents(__DIR__ . '/fixtures/accounts-openapi31.json'), true, 512, JSON_THROW_ON_ERROR);
        $document['paths']['/users/{id}']['get']['responses']['200'] = ['description' => 'any', 'content' => $content ?? [
            'application/json' => ['schema' => ['$ref' => '#/components/schemas/User']],
            'text/csv' => ['schema' => ['type' => 'string']],
            'image/*' => ['schema' => ['type' => 'string', 'format' => 'binary']],
        ]];
        return $document;
    }

    public static function setUpBeforeClass(): void
    {
        $contract = (new SpecificationNormalizer())->fromDocument(self::document());
        FixtureClient::load($contract, 'Example\\Alternatives');
    }

    public function testTheContentTypePicksTheCodec(): void
    {
        $http = new FixtureClient(
            new Response(200, ['Content-Type' => 'application/json'], '{"id":1,"name":"Ada"}'),
            new Response(200, ['Content-Type' => 'text/csv; charset=utf-8'], "id,name\n1,Ada\n"),
            new Response(200, ['Content-Type' => 'image/png'], 'PNG'),
        );
        \Example\Alternatives\AlternativesSDK::connect(new Connector('https://api.example.test/v1', http_errors: true, transport: $http));
        self::assertSame('Ada', \Example\Alternatives\Api\UsersApi::getById(1)->name);
        self::assertSame("id,name\n1,Ada\n", \Example\Alternatives\Api\UsersApi::getById(1));
        $response = \Example\Alternatives\Api\UsersApi::getById(1);
        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame('PNG', (string) $response->getBody());
        self::assertSame('application/json, text/csv, image/*', $http->requests[0]->getHeaderLine('Accept'));
    }

    public function testAnUndeclaredMediaTypeIsRejected(): void
    {
        $http = new FixtureClient(new Response(200, ['Content-Type' => 'application/xml'], '<a/>'));
        $this->expectException(\UnexpectedValueException::class);
        \Example\Alternatives\Api\UsersApi::getById(1, connector: new Connector('https://api.example.test/v1', http_errors: true, transport: $http));
    }

    public function testTheReturnTypeIsTheUnionOfTheRepresentations(): void
    {
        $method = new \ReflectionMethod(\Example\Alternatives\Api\UsersApi::class, 'getById');
        self::assertEqualsCanonicalizing(
            [\Example\Alternatives\DTOs\User::class, 'string', ResponseInterface::class],
            explode('|', (string) $method->getReturnType()),
        );
    }

    public function testASingleRepresentationKeepsItsShape(): void
    {
        $document = self::document(['application/json' => ['schema' => ['$ref' => '#/components/schemas/User']]]);
        FixtureClient::load((new SpecificationNormalizer())->fromDocument($document), 'Example\\SingleFormat');
        $method = new \ReflectionMethod(\Example\SingleFormat\Api\UsersApi::class, 'getById');
        self::assertSame(\Example\SingleFormat\DTOs\User::class, (string) $method->getReturnType());
    }

    public function testXmlAndJsonCanDeliverTheSameDto(): void
    {
        $user = ['schema' => ['$ref' => '#/components/schemas/User']];
        $document = self::document(['application/json' => $user, 'application/xml' => $user]);
        FixtureClient::load((new SpecificationNormalizer())->fromDocument($document), 'Example\\DualFormat');
        $http = new FixtureClient(
            new Response(200, ['Content-Type' => 'application/xml'], '<user><id>1</id><name>Ada</name></user>'),
            new Response(200, ['Content-Type' => 'application/json'], '{"id":1,"name":"Ada"}'),
        );
        \Example\DualFormat\DualFormatSDK::connect(new Connector('https://api.example.test/v1', http_errors: true, transport: $http));
        $user = \Example\DualFormat\Api\UsersApi::getById(1);
        self::assertInstanceOf(\Example\DualFormat\DTOs\User::class, $user);
        self::assertSame('Ada', $user->name);
        self::assertEquals($user, \Example\DualFormat\Api\UsersApi::getById(1));
    }

    public function testAStreamAndAStringCanShareAStatus(): void
    {
        $string = ['schema' => ['type' => 'string']];
        $document = self::document(['text/csv' => $string, 'application/jsonl' => $string]);
        FixtureClient::load((new SpecificationNormalizer())->fromDocument($document), 'Example\\Events');
        $http = new FixtureClient(new Response(200, ['Content-Type' => 'application/jsonl'], "\"one\"\n\"two\"\n"));
        $connector = new Connector('https://api.example.test/v1', http_errors: true, transport: $http);
        $result = \Example\Events\Api\UsersApi::getById(1, connector: $connector);
        self::assertSame(['one', 'two'], iterator_to_array($result, false));
    }
}
