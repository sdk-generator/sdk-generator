<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/** A legacy OAuth flow describes how an application obtains a bearer token. */
final class OAuthLegacyFlowsGenerationTest extends TestCase
{
    /** @param array<string, mixed> $scheme */
    private static function document(array $scheme, string $dialect): string
    {
        $paths = ['/me' => ['get' => ['operationId' => 'getMe', 'security' => [['oauth' => ['read']]],
            'responses' => ['200' => ['description' => 'ok', 'schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]]]]]];
        if ($dialect === 'swagger') {
            return json_encode(['swagger' => '2.0', 'info' => ['title' => 'Legacy', 'version' => '1'], 'host' => 'api.example.test', 'schemes' => ['https'],
                'paths' => $paths, 'securityDefinitions' => ['oauth' => $scheme]], JSON_THROW_ON_ERROR);
        }
        $paths['/me']['get']['responses']['200'] = ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]]]];
        return json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'Legacy', 'version' => '1'], 'servers' => [['url' => 'https://api.example.test']],
            'paths' => $paths, 'components' => ['securitySchemes' => ['oauth' => $scheme]]], JSON_THROW_ON_ERROR);
    }

    public function testAFlowThatDoesNotExistIsStillRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SpecificationNormalizer())->fromJson(self::document(['type' => 'oauth2', 'flows' => ['device' => ['tokenUrl' => 'https://a.example/token', 'scopes' => []]]], 'openapi'));
    }
}
