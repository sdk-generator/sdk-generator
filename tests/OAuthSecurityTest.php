<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Diagnostics\DocumentInspector;
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SDKClient\Authentication\{Bearer, Security};
use SDKClient\Authentication\OAuth2\ScopeAwareTokenProvider;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\Connector;

final class OAuthSecurityTest extends TestCase
{
    private const OPENAPI_FLOWS = ['clientCredentials' => ['tokenUrl' => 'https://auth.example.test/token', 'scopes' => ['read' => 'Read items']]];

    /** @return array<string, mixed> */
    private static function document(): array
    {
        $ok = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]]]]];
        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'OAuth API', 'version' => '1.0.0'],
            'servers' => [['url' => 'https://api.example.test']],
            'paths' => [
                '/items' => ['get' => ['operationId' => 'listItems', 'security' => [['OAuth2' => ['read']]], 'responses' => $ok]],
                '/me' => ['get' => ['operationId' => 'getMe', 'security' => [['Oidc' => []]], 'responses' => $ok]],
            ],
            'components' => ['securitySchemes' => [
                'OAuth2' => ['type' => 'oauth2', 'flows' => self::OPENAPI_FLOWS],
                'Oidc' => ['type' => 'openIdConnect', 'openIdConnectUrl' => 'https://auth.example.test/.well-known/openid-configuration'],
                'Key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'],
            ]],
        ];
    }

    private static function normalize(array $document): \SDKGenerator\Generator\Contract\ApiContract
    {
        return (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
    }

    public function testOAuth2AndOpenIdConnectSchemesAreAcceptedWithTheirScopes(): void
    {
        $contract = self::normalize(self::document());
        $types = [];
        foreach ($contract->securitySchemes as $scheme) {
            $types[$scheme->name] = $scheme->type;
        }
        self::assertSame(['OAuth2' => 'oauth2', 'Oidc' => 'openIdConnect', 'Key' => 'apiKey'], $types);
        self::assertSame([['OAuth2' => ['read']]], $contract->operations[0]->securityRequirements);
        self::assertSame([['Oidc' => []]], $contract->operations[1]->securityRequirements);
    }

    public function testSwagger2OAuth2IsAccepted(): void
    {
        $contract = self::normalize([
            'swagger' => '2.0',
            'info' => ['title' => 'Old API', 'version' => '1'],
            'host' => 'api.example.test',
            'schemes' => ['https'],
            'basePath' => '/v1',
            'paths' => ['/items' => ['get' => ['operationId' => 'listItems', 'security' => [['Auth' => ['read']]], 'responses' => ['204' => ['description' => 'none']]]]],
            'securityDefinitions' => ['Auth' => ['type' => 'oauth2', 'flow' => 'accessCode', 'authorizationUrl' => 'https://auth.example.test/authorize', 'tokenUrl' => 'https://auth.example.test/token', 'scopes' => ['read' => 'Read']]],
        ]);
        self::assertSame('oauth2', $contract->securitySchemes[0]->type);
    }

    /** @return iterable<string, array{callable(array): array, string}> */
    public static function malformed(): iterable
    {
        yield 'oauth2 without flows' => [static function (array $d): array { $d['components']['securitySchemes']['OAuth2'] = ['type' => 'oauth2']; return $d; }, 'at least one flow'];
        yield 'empty flows' => [static function (array $d): array { $d['components']['securitySchemes']['OAuth2']['flows'] = []; return $d; }, 'at least one flow'];
        yield 'unknown flow' => [static function (array $d): array { $d['components']['securitySchemes']['OAuth2']['flows'] = ['magic' => []]; return $d; }, 'Unknown OAuth2 flow'];
        yield 'missing token url' => [static function (array $d): array { $d['components']['securitySchemes']['OAuth2']['flows']['clientCredentials'] = ['scopes' => []]; return $d; }, 'must declare tokenUrl'];
        yield 'missing scopes' => [static function (array $d): array { $d['components']['securitySchemes']['OAuth2']['flows']['clientCredentials'] = ['tokenUrl' => 'https://x.test/t']; return $d; }, 'scopes as an object'];
        yield 'openid without url' => [static function (array $d): array { $d['components']['securitySchemes']['Oidc'] = ['type' => 'openIdConnect']; return $d; }, 'openIdConnectUrl'];
        yield 'scopes on an api key' => [static function (array $d): array { $d['paths']['/items']['get']['security'] = [['Key' => ['read']]]; return $d; }, 'Scopes are only valid'];
    }

    /** @param callable(array): array $break */
    #[\PHPUnit\Framework\Attributes\DataProvider('malformed')]
    public function testMalformedDeclarationsAreRefused(callable $break, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/' . preg_quote($message, '/') . '/');
        self::normalize($break(self::document()));
    }

    public function testTheAuditorAcceptsWellFormedSchemesAndReportsBrokenOnes(): void
    {
        $codes = static fn (array $document): array => array_map(
            static fn ($issue): string => $issue->code,
            (new DocumentInspector())->inspect(json_encode($document, JSON_THROW_ON_ERROR), sourceName: 'oauth.json')['diagnostics'],
        );
        self::assertNotContains('unsupported_security_scheme', $codes(self::document()));
        self::assertNotContains('unsupported_security_scopes', $codes(self::document()));
        $broken = self::document();
        $broken['components']['securitySchemes']['OAuth2'] = ['type' => 'oauth2', 'flows' => []];
        self::assertContains('unsupported_security_scheme', $codes($broken));
    }

    public function testOperationScopesUseTheOriginalArgumentsOnEachCall(): void
    {
        $requirements = [
            ['oauth' => ['read:{team-key}:{region}', 'fixed%20scope'], 'key' => []],
            ['oauth' => ["write:'{team-key}", 'subject:{id}']],
        ];
        $source = PhpLiteral::export($requirements, bindings: ['team-key' => 'team', 'region' => 'path->region']);
        $build = eval('return static fn (string $team, object $path) => ' . $source . ';');
        $path = (object) ['region' => 'west%2F'];
        self::assertSame([
            ['oauth' => ['read:shop/eu:west%2F', 'fixed%20scope'], 'key' => []],
            ['oauth' => ["write:'shop/eu", 'subject:{id}']],
        ], $build('shop/eu', $path));
        self::assertSame('read:{region}:west%2F', $build('{region}', $path)[0]['oauth'][0]);
        self::assertSame($requirements, eval('return ' . PhpLiteral::export($requirements) . ';'));
    }

    public function testScopeBindingsOnlyAcceptGeneratedNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PhpLiteral::export('read:{team}', bindings: ['team' => 'path->team()']);
    }

    public function testScopesUsePathAndAccountValuesBeforeUriEncoding(): void
    {
        $document = self::document();
        $document['components']['securitySchemes']['OAuth2']['flows']['clientCredentials']['scopes']['read:{team}:{subject}'] = 'Team member';
        $document['paths'] = ['/items/{team}' => ['get' => [
            'operationId' => 'readTeam',
            'security' => [['OAuth2' => ['read:{team}:{subject}']]],
            'parameters' => [['in' => 'path', 'name' => 'team', 'required' => true, 'schema' => ['type' => 'string']]],
            'responses' => [204 => ['description' => 'ok']],
        ]]];
        FixtureClient::load(self::normalize($document), 'Example\Scopes');
        $provider = new class implements ScopeAwareTokenProvider {
            public function accessToken(): string { return 'sample'; }
            public function grantedScopes(): array { return ['read:eu/shop:ana']; }
            public function invalidate(?string $rejected = null): bool { return false; }
        };
        $http = new FixtureClient(new Response(204));
        $connector = new Connector('https://api.example.test', http_errors: true, transport: $http,
            security: new Security(['OAuth2' => new Bearer($provider)]));
        \Example\Scopes\ScopesSDK::connect($connector);
        \Example\Scopes\Api\ItemsApi::getByTeam('eu/shop', scopeSubject: 'ana');
        self::assertSame('/items/eu%2Fshop', $http->requests[0]->getUri()->getPath());
        self::assertSame('Bearer sample', $http->requests[0]->getHeaderLine('Authorization'));
        $this->expectException(\InvalidArgumentException::class);
        try {
            \Example\Scopes\Api\ItemsApi::getByTeam('eu/shop', scopeSubject: 'bob');
        } finally {
            self::assertCount(1, $http->requests);
        }
    }
}
