<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Diagnostics\ContractAuditor;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/** A `mutualTLS` scheme (OpenAPI 3.1): the client presents a certificate in the TLS handshake. */
final class MutualTlsGenerationTest extends TestCase
{
    private static function spec(string $version = '3.1.0'): string
    {
        $document = json_decode((string) file_get_contents(__DIR__ . '/fixtures/mutual-tls-openapi31.json'), true, 512, JSON_THROW_ON_ERROR);
        $document['openapi'] = $version;
        return json_encode($document, JSON_THROW_ON_ERROR);
    }

    public function testOnlyOpenApi31HasMutualTls(): void
    {
        foreach (['3.0.3', '3.0.0'] as $version) {
            try {
                (new SpecificationNormalizer())->fromJson(self::spec($version));
                self::fail("mutualTLS accepted in OpenAPI $version.");
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('Unsupported security scheme type', $exception->getMessage());
            }
        }
    }

    public function testMutualTlsRequirementsCanNameRolesInOpenApi31(): void
    {
        $document = json_decode(self::spec(), true, 512, JSON_THROW_ON_ERROR);
        $document['paths']['/secure']['get']['security'] = [['mtls' => ['read']]];
        $contract = (new SpecificationNormalizer())->fromDocument($document, strict: true);
        $requirements = array_column($contract->operations, 'securityRequirements', 'operationId');
        self::assertSame([['mtls' => ['read']]], $requirements['getSecure']);
        self::assertSame([], $requirements['getPublic']);
    }

    public function testTheAuditorDoesNotFlagTheScheme(): void
    {
        $document = json_decode(self::spec(), true, 512, JSON_THROW_ON_ERROR);
        $codes = array_map(static fn ($issue): string => $issue->code, (new ContractAuditor())->audit($document, 'mutual-tls.json'));
        self::assertNotContains('unsupported_security_scheme', $codes);

        $document['openapi'] = '3.0.3'; // not a scheme OpenAPI 3.0 has
        $codes = array_map(static fn ($issue): string => $issue->code, (new ContractAuditor())->audit($document, 'mutual-tls.json'));
        self::assertContains('unsupported_security_scheme', $codes);
    }
}
