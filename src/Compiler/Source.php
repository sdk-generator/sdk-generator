<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKGenerator\Generator\Contract\ApiContract;
use SDKGenerator\Generator\Parsing\ForeignSpecification;
use SDKGenerator\Generator\Parsing\RamlDocument;
use SDKGenerator\Generator\Parsing\SpecificationData;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;

/** A single input document or an explicitly enabled local reference graph. */
final class Source
{
    /** @var list<string> */
    public private(set) array $notes = [];

    public private(set) string $conversionCode = '';

    /** @param array<string,mixed>|null $environment */
    public function read(
        string $file,
        bool $strict = false,
        bool $validateFormats = false,
        bool $resolveLocal = false,
        ?string $referenceRoot = null,
        ?string $server = null,
        ?array $environment = null,
        bool $repair = false,
        bool $skipUnsupported = false,
    ): ApiContract {
        $this->notes = [];
        $this->conversionCode = '';
        if (!stream_is_local($file) || !is_file($file) || !is_readable($file)) {
            throw new \InvalidArgumentException("Expected a readable local contract: $file.");
        }
        if (($repair || $skipUnsupported) && $strict) {
            throw new \InvalidArgumentException('Strict audit requires a complete, unmodified contract.');
        }
        $normalizer = new SpecificationNormalizer(
            validateFormats: $validateFormats, skipUnsupported: $skipUnsupported, origin: $server,
            repair: $repair,
        );
        try {
            if ($resolveLocal) {
                if ($environment !== null) {
                    throw new \InvalidArgumentException('Local reference graphs require OpenAPI or Swagger.');
                }
                return $normalizer->fromFile($file, $strict, $referenceRoot);
            }
            if ($referenceRoot !== null) {
                throw new \InvalidArgumentException('A reference root requires local reference resolution.');
            }
            $document = $this->decode((string) file_get_contents($file), $file, $environment);
            return $normalizer->fromDocument($document, $strict, $file);
        } finally {
            array_push($this->notes, ...$normalizer->warnings);
            foreach ($normalizer->skippedOperations() as $operation => $reason) {
                $this->notes[] = "Skipped $operation ($reason)";
            }
            foreach ($normalizer->repairs() as $change) {
                $this->notes[] = $change['where'] . ' ' . $change['message'];
            }
        }
    }

    /**
     * @param array<string,mixed>|null $environment
     * @return array<mixed>
     */
    public function decode(string $source, ?string $file = null, ?array $environment = null, ?string $format = null): array
    {
        $this->notes = [];
        $this->conversionCode = '';
        $source = ltrim($source, "\xEF\xBB\xBF \t\r\n");
        $document = null;
        if (RamlDocument::matches($source)) {
            $converted = ForeignSpecification::convert($source, $file);
        } else {
            $format ??= str_starts_with($source, '{') || str_ends_with(strtolower($file ?? ''), '.json') ? 'json' : 'yaml';
            $document = match ($format) {
                'json' => SpecificationData::json($source),
                'yaml' => SpecificationData::yaml($source),
                default => throw new \InvalidArgumentException("Unsupported input format: $format"),
            };
            if (is_array($document) && !isset($document['openapi']) && !isset($document['swagger'])) {
                $converted = ForeignSpecification::fromDocument($document, $environment);
            }
        }
        unset($source);
        if ($environment !== null && !in_array($converted['code'] ?? null, ['postman_inference', 'har_inference'], true)) {
            throw new \InvalidArgumentException('An environment requires a Postman collection or HTTP Archive.');
        }
        if (isset($converted)) {
            $document = SpecificationData::maps($converted['document']);
            $this->conversionCode = $converted['code'];
            $this->notes = $converted['notes'];
        }
        if (!is_array($document) || array_is_list($document)) {
            throw new \InvalidArgumentException('API specification must be an object.');
        }
        return $document;
    }
}
