<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Diagnostics\DocumentInspector;
use SDKGenerator\Generator\Parsing\ForeignSpecification;

final class InsomniaInputTest extends TestCase
{
    public function testTheHttpCollectionKeepsRequestsAndInfersTypesFromItsExamples(): void
    {
        $result = ForeignSpecification::convert((string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'));
        self::assertNotNull($result);
        self::assertSame('insomnia_inference', $result['code']);
        $document = $result['document'];
        self::assertSame('Widget API', $document['info']['title']);
        self::assertSame([['url' => 'https://api.example.test']], $document['servers']);
        $get = $document['paths']['/v1/widgets/{widgetId}']['get'];
        self::assertSame(['Widgets'], $get['tags']);
        self::assertSame([['bearerAuth' => []]], $get['security']);
        $schemas = array_column($get['parameters'], 'schema', 'name');
        self::assertSame(['type' => 'integer'], $schemas['widgetId']);
        self::assertSame(['type' => 'integer'], $schemas['limit']);
        self::assertSame(['type' => 'string'], $schemas['view']);
        self::assertSame(['type' => 'string'], $schemas['X-Trace']);
        self::assertArrayNotHasKey('hidden', $schemas);
        self::assertArrayHasKey('application/json', $get['responses'][200]['content']);

        $post = $document['paths']['/v1/widgets']['post'];
        self::assertSame([], $post['security']);
        self::assertArrayHasKey('application/json', $post['requestBody']['content']);
        self::assertArrayHasKey(201, $post['responses']);
        self::assertStringContainsString('scripts are ignored', implode("\n", $result['notes']));
        $json = json_encode($document, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('example-only-credential', $json);
        self::assertStringNotContainsString('example-only-trace', $json);
        self::assertTrue((new DocumentInspector())->inspect($json)['strictlyAccepted']);
    }

    public function testAnInlineDesignUsesItsOwnOpenApiDocument(): void
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Inside the design', 'version' => '1.0.0'],
            'components' => ['schemas' => ['EmptyObject' => ['const' => new \stdClass()]]],
            'paths' => [
                '/widgets' => ['get' => ['responses' => [
                    '200' => ['description' => 'OK'],
                ]]],
            ],
        ];
        $design = ['type' => 'spec.insomnia.rest/5.0', 'name' => 'Outer design', 'spec' => ['contents' => $document]];
        $source = json_encode($design, JSON_THROW_ON_ERROR);
        $result = ForeignSpecification::convert($source);
        self::assertSame('insomnia_design', $result['code'] ?? null);
        self::assertSame(json_encode($document, JSON_THROW_ON_ERROR), json_encode($result['document'] ?? null, JSON_THROW_ON_ERROR));
    }

    public function testASeparateDesignFileIsReportedWithoutTryingToReadIt(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pass that file to the generator');
        ForeignSpecification::convert("type: spec.insomnia.rest/5.0\nspec:\n  file: other.yaml\n");
    }

    public function testAConfidentialEnvironmentValueCannotBecomeTheSdkServer(): void
    {
        $source = str_replace(
            '    base_url: https://api.example.test/v1',
            "    base_url: https://api.example.test/v1\n  confidentialKeys: [base_url]",
            (string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('use an unambiguous public base environment URL for base_url');
        ForeignSpecification::convert($source);
    }

    public function testFolderEnvironmentCannotSilentlyPickTheRootServer(): void
    {
        $source = str_replace(
            '  - name: Widgets',
            "  - name: Widgets\n    environment: {base_url: 'https://folder.example.test'}",
            (string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('use an unambiguous public base environment URL for base_url');
        ForeignSpecification::convert($source);
    }

    public function testRequestsForAnotherOriginDoNotShareTheSameSdkConfiguration(): void
    {
        $source = str_replace(
            '{{ base_url }}/widgets',
            'https://other.example.test/v1/widgets',
            (string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('export a separate Insomnia collection for each HTTP origin');
        ForeignSpecification::convert($source);
    }

    public function testSavedAuthorizationHeadersDoNotSilentlyProduceOpenOperations(): void
    {
        $source = str_replace(
            '  - name: X-Trace',
            '  - name: Authorization',
            (string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('move credentials to the authentication settings');
        ForeignSpecification::convert($source);
    }

    public function testAnApiKeyNameMustBeLiteral(): void
    {
        $source = str_replace(
            '  type: bearer',
            "  type: apikey\n  key: '{{ _.header_name }}'",
            (string) file_get_contents(__DIR__ . '/fixtures/insomnia-v5.yaml'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('an Insomnia API key needs a literal header or query name');
        ForeignSpecification::convert($source);
    }
}
