<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Parsing;

use InvalidArgumentException;

/**
 * Recognises a specification that is not OpenAPI or Swagger and converts it to the OpenAPI 3.1 document it describes:
 * a Postman collection, an HTTP Archive (HAR, read through the Postman conversion) or a RAML document. It also unwraps the
 * OpenAPI document in an Insomnia API design export or reads its HTTP collections through the Postman conversion.
 */
final class ForeignSpecification
{
    private const string INSOMNIA_DESIGN_TYPE = 'spec.insomnia.rest/5.0';

    /**
     * @param string $source the file's text
     * @param string|null $path where it was read from (RAML reads its `!include` and `uses` files next to it)
     * @param array<string, mixed>|null $postmanEnvironment a Postman environment whose values resolve the collection's variables
     * @return array{format: string, code: string, document: array<string, mixed>, notes: list<string>}|null null for OpenAPI or Swagger
     */
    public static function convert(string $source, ?string $path = null, ?array $postmanEnvironment = null): ?array
    {
        if (RamlDocument::matches($source)) {
            $raml = new RamlDocument();
            $document = $raml->toOpenApi($source, $path);
            return ['format' => 'RAML', 'code' => 'raml_conversion', 'document' => $document, 'notes' => $raml->notes()];
        }
        $trimmed = ltrim($source, "\xEF\xBB\xBF \t\r\n");
        $decoded = match (true) {
            str_starts_with($trimmed, '{') => json_decode($trimmed, true),
            str_contains($trimmed, 'insomnia.rest/5.0') => SpecificationData::yaml($trimmed),
            default => null,
        };
        if (is_array($decoded) && ($decoded['type'] ?? null) === self::INSOMNIA_DESIGN_TYPE && str_starts_with($trimmed, '{')) {
            // Keep literal identity inside schema keywords such as an enum containing an empty object.
            $decoded = SpecificationData::json($trimmed);
        }
        return self::fromDocument($decoded, $postmanEnvironment);
    }

    /**
     * @param array<string,mixed>|null $postmanEnvironment
     * @return array{format:string,code:string,document:array<string,mixed>,notes:list<string>}|null
     */
    public static function fromDocument(mixed $decoded, ?array $postmanEnvironment = null): ?array
    {
        if (is_array($decoded) && ($decoded['type'] ?? null) === self::INSOMNIA_DESIGN_TYPE) {
            $document = $decoded['spec']['contents'] ?? null;
            if (is_string($document)) {
                $document = SpecificationData::yaml($document);
            }
            if (!is_array($document) || (!isset($document['openapi']) && !isset($document['swagger']))) {
                throw new InvalidArgumentException(
                    'An Insomnia API design export must contain an inline OpenAPI or Swagger document in spec.contents. '
                    . 'If it refers to a separate file, pass that file to the generator.',
                );
            }
            return ['format' => 'Insomnia API design', 'code' => 'insomnia_design', 'document' => $document, 'notes' => []];
        }
        if (is_array($decoded) && ($decoded['type'] ?? null) === InsomniaCollection::TYPE) {
            $insomnia = new InsomniaCollection();
            $postman = new PostmanCollection();
            $document = $postman->toOpenApi($insomnia->toPostman($decoded));
            if (!is_array($document['paths'])) {
                throw new InvalidArgumentException('The Insomnia collection contains no supported HTTP requests.');
            }
            return ['format' => 'Insomnia collection', 'code' => 'insomnia_inference', 'document' => $document, 'notes' => [...$insomnia->notes(), ...$postman->notes()]];
        }
        if (PostmanCollection::matches($decoded)) {
            $postman = new PostmanCollection();
            $document = $postman->toOpenApi($decoded, $postmanEnvironment);
            return ['format' => 'Postman collection', 'code' => 'postman_inference', 'document' => $document, 'notes' => $postman->notes()];
        }
        if (HarArchive::matches($decoded)) {
            $har = new HarArchive();
            $collection = $har->toPostman($decoded);
            $postman = new PostmanCollection();
            $document = $postman->toOpenApi($collection, $postmanEnvironment);
            return ['format' => 'HTTP Archive', 'code' => 'har_inference', 'document' => $document, 'notes' => [...$har->notes(), ...$postman->notes()]];
        }
        return null;
    }
}
