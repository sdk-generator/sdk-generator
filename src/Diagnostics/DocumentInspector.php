<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Diagnostics;

use SDKGenerator\Generator\Compiler;
use SDKGenerator\Generator\Compiler\Names;
use SDKGenerator\Generator\Compiler\Source;
use SDKGenerator\Generator\Generation\PhpOperationNameResolver;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;

/** String inspection stays in memory; explicit file inspection reads a confined local graph. */
final class DocumentInspector
{
    public function inspectFile(string $file, ?string $referenceRoot = null, ?string $server = null, bool $validateFormats = false): array
    {
        try {
            return $this->inspectBundle((new \SDKGenerator\Generator\Parsing\LocalFileBundler())->bundle($file, $referenceRoot), $server, $validateFormats);
        } catch (\SDKGenerator\Generator\Parsing\FileReferenceException $exception) {
            return [
                'source' => realpath($file) ?: $file,
                'sourceSha256' => null,
                'status' => 'unsupported', 'normalized' => false, 'generatable' => false, 'strictlyAccepted' => false,
                'diagnostics' => [$exception->diagnostic],
            ];
        }
    }

    public function inspectBundle(\SDKGenerator\Generator\Parsing\DocumentBundle $bundle, ?string $server = null, bool $validateFormats = false): array
    {
        $json = json_encode($bundle->document, JSON_THROW_ON_ERROR);
        $report = $this->inspect($json, sourceName: $bundle->source, server: $server, validateFormats: $validateFormats);
        $report['sourceSha256'] = $bundle->sourceSha256;
        $report['bundleSha256'] = hash('sha256', $json);
        $report['sources'] = $bundle->sources;
        $report['diagnostics'] = array_map($bundle->mapDiagnostic(...), $report['diagnostics']);
        return $report;
    }

    /** @param array<string,mixed>|null $environment */
    public function inspect(
        string $source,
        ?string $format = 'json',
        string $sourceName = '<input>',
        ?string $path = null,
        ?array $environment = null,
        ?string $server = null,
        bool $validateFormats = false,
    ): array
    {
        $diagnostics = [];
        $normalized = false;
        $generated = false;
        try {
            $reader = new Source();
            $document = $reader->decode($source, $path, $environment, $format);
            $diagnostics = (new ContractAuditor())->audit(\SDKGenerator\Generator\Parsing\MediaRanges::resolve(\SDKGenerator\Generator\Parsing\EnumUnions::collapse($document)), $sourceName);
            foreach ($reader->notes as $note) {
                $diagnostics[] = new Diagnostic($reader->conversionCode, 'warning', '', $note, $sourceName);
            }
            $normalizer = new SpecificationNormalizer(validateFormats: $validateFormats, origin: $server, repair: true);
            $contract = $normalizer->fromDocument($document);
            $normalized = true;
            foreach ($normalizer->warnings as $warning) {
                $diagnostics[] = new Diagnostic('media_choice', 'warning', '', $warning, $sourceName);
            }
            // A defect the generator repaired so the SDK can be built is an error for `--strict`, and the report says what it did.
            foreach ($normalizer->repairs() as $repair) {
                $diagnostics[] = new Diagnostic('repaired_defect', 'error', '', "{$repair['where']}: {$repair['message']}", $sourceName);
            }
            $schemas = isset($document['swagger']) ? '/definitions' : '/components/schemas';
            $reserved = [];
            foreach ($contract->models as $model) {
                if (PhpOperationNameResolver::isReserved($model->name)) {
                    $reserved[Names::type($model->name)] = $model->name;
                }
            }
            $compiler = new Compiler('Inspection\\Probe', 'example/inspection-probe');
            foreach ($compiler->files($contract) as $path => $sourceCode) {
                if (!$reserved || !str_starts_with($path, 'src/DTOs/')) {
                    continue;
                }
                $name = basename($path, '.php');
                if (isset($reserved[$name])) {
                    $schema = $reserved[$name];
                    $diagnostics[] = new Diagnostic(
                        'renamed_reserved_class', 'warning', JsonPointer::append($schemas, $schema),
                        "The reserved PHP name '$schema' was emitted as $name.", $sourceName,
                    );
                }
            }
            $generated = true;
        } catch (\Throwable $exception) {
            $diagnostics[] = new Diagnostic($normalized ? 'generation_failed' : 'normalization_failed', 'error', '', $exception->getMessage(), $sourceName);
        }
        usort($diagnostics, static fn (Diagnostic $a, Diagnostic $b): int => [$a->pointer, $a->code, $a->operationId] <=> [$b->pointer, $b->code, $b->operationId]);
        $errors = count(array_filter($diagnostics, static fn (Diagnostic $diagnostic): bool => $diagnostic->severity === 'error'));
        return [
            'source' => $sourceName,
            'sourceSha256' => hash('sha256', $source),
            'status' => !$normalized ? 'unsupported' : ($diagnostics !== [] || !$generated ? 'partial' : 'supported'),
            'normalized' => $normalized,
            'generatable' => $generated,
            'strictlyAccepted' => $generated && $errors === 0,
            'diagnostics' => $diagnostics,
        ];
    }
}
