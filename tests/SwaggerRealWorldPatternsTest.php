<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/** Patterns the Swagger Petstore (Swagger 2.0) uses and real Swagger documents share. */
final class SwaggerRealWorldPatternsTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function document(): array
    {
        return [
            'swagger' => '2.0',
            'info' => ['title' => 'Pets', 'version' => '1'],
            'host' => 'pets.example.com',
            'schemes' => ['https'],
            'paths' => [
                '/pet' => ['post' => [
                    'operationId' => 'addPet',
                    // JSON first, an XML twin of the same schema after it.
                    'consumes' => ['application/json', 'application/xml'],
                    'produces' => ['application/json', 'application/xml'],
                    'parameters' => [['in' => 'body', 'name' => 'body', 'required' => true, 'schema' => ['$ref' => '#/definitions/Pet']]],
                    // Only the failure is described: the success is not.
                    'responses' => ['405' => ['description' => 'Invalid input']],
                ]],
                '/pets' => ['post' => [
                    'operationId' => 'addPets',
                    'consumes' => ['application/json'],
                    'parameters' => [['in' => 'body', 'name' => 'body', 'required' => true, 'schema' => ['type' => 'array', 'items' => ['$ref' => '#/definitions/Pet']]]],
                    'responses' => ['default' => ['description' => 'ok']],
                ]],
                '/pet/{id}' => ['get' => [
                    'operationId' => 'getPet',
                    'produces' => ['application/json', 'application/xml'],
                    'parameters' => [['in' => 'path', 'name' => 'id', 'required' => true, 'type' => 'integer', 'format' => 'int64']],
                    'responses' => ['200' => ['description' => 'ok', 'schema' => ['$ref' => '#/definitions/Pet']]],
                ]],
            ],
            'definitions' => ['Pet' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]],
        ];
    }

    public function testAnXmlOnlyBodyUsesXml(): void
    {
        $document = self::document();
        $document['paths']['/pet']['post']['consumes'] = ['application/xml'];
        $api = (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
        $operation = array_find($api->operations, static fn ($op) => $op->operationId === 'addPet');
        self::assertSame('application/xml', $operation->requestBody->mediaType);
    }

    public function testAnOperationWithoutAnyResponseIsStillRefused(): void
    {
        $document = self::document();
        $document['paths']['/pet']['post']['responses'] = [];
        $this->expectException(\InvalidArgumentException::class);
        (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function formDocument(array $fields, ?array $consumes): array
    {
        $document = self::document();
        $operation = ['operationId' => 'redirectTo', 'parameters' => $fields, 'responses' => ['302' => ['description' => 'redirect']]];
        if ($consumes !== null) {
            $operation['consumes'] = $consumes;
        }
        $document['paths']['/redirect-to'] = ['post' => $operation];
        return $document;
    }

    public function testAnExplicitEmptyConsumesIsStillRefusedForAForm(): void
    {
        $document = self::formDocument([['in' => 'formData', 'name' => 'url', 'type' => 'string']], []);
        $this->expectException(\InvalidArgumentException::class);
        (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
    }

    public function testAFormWithAnotherDeclaredMediaIsStillRefused(): void
    {
        $document = self::formDocument([['in' => 'formData', 'name' => 'url', 'type' => 'string']], ['application/json']);
        $this->expectException(\InvalidArgumentException::class);
        (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR));
    }
}
