<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use SDKClient\Authentication\{Bearer, Security};
use SDKClient\Authentication\OAuth2\ScopeAwareTokenProvider;
use SDKGenerator\Generator\Diagnostics\ContractAuditor;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\Connector;

final class SecurityRolesTest extends TestCase
{
    private const DOCUMENT = [
        'openapi' => '3.1.0',
        'info' => ['title' => 'Roles', 'version' => '1'],
        'servers' => [['url' => 'https://api.example.test']],
        'components' => ['securitySchemes' => [
            'key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'],
            'token' => ['type' => 'http', 'scheme' => 'bearer'],
        ]],
        'security' => [['key' => ['operator']], ['token' => ['payments.read']]],
        'paths' => [
            '/payments' => ['get' => ['operationId' => 'listPayments', 'responses' => [204 => ['description' => 'OK']]]],
        ],
    ];

    public function testRolesStayInTheContractWithoutBecomingOAuthScopesOrRemovingAuthentication(): void
    {
        $contract = (new SpecificationNormalizer())->fromDocument(self::DOCUMENT, strict: true);
        self::assertSame(self::DOCUMENT['security'], $contract->operations[0]->securityRequirements);
        FixtureClient::load($contract, 'Example\Roles');

        $provider = $this->createMock(ScopeAwareTokenProvider::class);
        $provider->method('accessToken')->willReturn('sample');
        $provider->expects(self::never())->method('grantedScopes');
        $http = new FixtureClient(new Response(204));
        $connector = new Connector('https://api.example.test', http_errors: true, transport: $http,
            security: new Security(['token' => new Bearer($provider)]));
        \Example\Roles\Api\PaymentsApi::get(connector: $connector);
        self::assertSame('Bearer sample', $http->requests[0]->getHeaderLine('Authorization'));

        $this->expectException(\InvalidArgumentException::class);
        try {
            \Example\Roles\Api\PaymentsApi::get(connector: new Connector('https://api.example.test', http_errors: true, transport: $http));
        } finally {
            self::assertCount(1, $http->requests);
        }
    }

    public function testOpenApi30StillRejectsRolesOutsideOAuth(): void
    {
        $document = ['openapi' => '3.0.3'] + self::DOCUMENT;
        self::assertContains('unsupported_security_scopes', array_column((new ContractAuditor())->audit($document), 'code'));
        $this->expectExceptionMessage('Scopes are only valid for OAuth2 and OpenID Connect');
        (new SpecificationNormalizer())->fromDocument($document);
    }

    public function testAnOperationCannotDeclareNonStringRoles(): void
    {
        $document = self::DOCUMENT;
        $document['paths']['/payments']['get']['security'] = [['token' => [false]]];
        $issues = (new ContractAuditor())->audit($document);
        self::assertSame('/paths/~1payments/get/security/0/token', $issues[0]->pointer);
        $this->expectExceptionMessage('Invalid security scopes or roles');
        (new SpecificationNormalizer())->fromDocument($document);
    }
}
