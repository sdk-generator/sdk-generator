<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Contract\OperationDefinition;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;

final class ReaderTest extends TestCase
{
    private const array RECORD = ['schema' => ['$ref' => '#/components/schemas/Record']];

    private static function read(array $responses, array $request = []): OperationDefinition
    {
        $operation = ['operationId' => 'submit', 'responses' => $responses];
        if ($request) {
            $operation['requestBody'] = ['required' => true, 'content' => $request];
        }

        return (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.2.0',
            'info' => ['title' => 'Events', 'version' => '1'],
            'servers' => [['url' => 'https://events.example.test']],
            'paths' => ['/events' => ['post' => $operation]],
            'components' => ['schemas' => [
                'Record' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            ]],
        ], strict: true)->operations[0];
    }

    public function testStructuredMediaAndNdjsonShareTheNormalizedSchemas(): void
    {
        $operation = self::read([
            200 => ['description' => 'Entry', 'content' => ['application/xml' => self::RECORD]],
            202 => ['description' => 'Events', 'content' => ['application/ndjson' => ['itemSchema' => self::RECORD['schema']]]],
        ], ['application/yaml' => self::RECORD, 'application/xml' => self::RECORD]);

        $body = $operation->requestBody;
        self::assertSame(['application/yaml', 'application/xml'], array_column($body->content, 'mediaType'));
        self::assertSame($body->schema, $body->content[0]->schema);
        foreach ($operation->responses as $response) {
            self::assertSame('Record', $response->schema->reference);
            self::assertSame($response->schema, $response->content[0]->schema);
        }
    }

    public function testBinaryAlternativeWithoutSchemaPreservesTheStream(): void
    {
        $operation = self::read([
            200 => ['description' => 'Download', 'content' => [
                'application/json' => self::RECORD,
                'application/pdf' => [],
            ]],
            204 => ['description' => 'Empty', 'content' => ['application/json' => self::RECORD]],
        ]);
        [$download, $empty] = $operation->responses;
        self::assertSame('Record', $download->schema->reference);
        self::assertSame('binary', $download->content[1]->schema->format);
        self::assertNull($empty->schema);
        self::assertSame('Record', $empty->content[0]->schema->reference);
    }

    public function testDistinctJsonFormatsCanUseDistinctSchemas(): void
    {
        $content = ['application/json' => self::RECORD, 'application/vnd.short+json' => ['schema' => ['type' => 'string']]];
        $operation = self::read([200 => ['description' => 'Item', 'content' => $content]], $content);
        foreach ([$operation->requestBody, $operation->responses[0]] as $body) {
            self::assertSame('Record', $body->content[0]->schema->reference);
            self::assertSame('string', $body->content[1]->schema->kind->value);
        }
    }

    public function testBinaryUploadChoicesUseTheDeclaredMedia(): void
    {
        $file = ['schema' => ['type' => 'string', 'format' => 'binary']];
        $operation = self::read([204 => ['description' => 'Saved']], ['image/png' => $file, 'image/jpeg' => $file]);
        $body = $operation->requestBody;
        self::assertSame('image/png', $body->mediaType);
        self::assertSame(['image/png', 'image/jpeg'], array_column($body->content, 'mediaType'));
        self::assertSame($body->schema, $body->content[0]->schema);
        self::assertSame('binary', $body->content[1]->schema->format);
    }

    public function testUnresolvedReferenceInASecondaryRepresentationFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unresolved local reference');
        self::read([200 => ['description' => 'Item', 'content' => [
            'application/json' => self::RECORD,
            'application/xml' => ['schema' => ['$ref' => '#/components/schemas/MissingRecord']],
        ]]]);
    }
}
