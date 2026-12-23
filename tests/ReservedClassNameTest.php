<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Diagnostics\DocumentInspector;
use PHPUnit\Framework\TestCase;

/**
 * A schema called `Default` or `List` has no PHP class of that name. The last segment of a DTO's name gets a suffix: the singular
 * of its category folder at the top level (`DTOs\List` -> `DTOs\ListDTO`), the singular of the folder that holds it below that.
 * Nothing else about the schema changes, and the rename is reported. Enums need none of this: every enum ends in Enum.
 */
final class ReservedClassNameTest extends TestCase
{
    private const STATUS = ['type' => 'string', 'enum' => ['open', 'closed']];

    /** @param array<string, mixed> $schemas @return array<string, mixed> */
    private static function document(array $schemas, string $statusRef = 'Default'): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Reserved API', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.test']],
            'paths' => ['/items' => ['get' => [
                'operationId' => 'listItems',
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Item']]]]],
            ]]],
            'components' => ['schemas' => $schemas + ['Item' => ['type' => 'object', 'properties' => [
                'status' => ['$ref' => '#/components/schemas/' . $statusRef],
                'name' => ['type' => 'string'],
            ]]]],
        ];
    }

    public function testTheRenameIsReportedAsAWarningAtTheSchema(): void
    {
        $json = json_encode(self::document(['Default' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer']]]]), JSON_THROW_ON_ERROR);
        $report = (new DocumentInspector())->inspect($json);
        self::assertTrue($report['generatable']);
        self::assertTrue($report['strictlyAccepted']);
        $renames = array_values(array_filter($report['diagnostics'], static fn ($d): bool => $d->code === 'renamed_reserved_class'));
        self::assertCount(1, $renames);
        self::assertSame('warning', $renames[0]->severity);
        self::assertSame('/components/schemas/Default', $renames[0]->pointer);
        self::assertStringContainsString('Default', $renames[0]->message);
        self::assertStringContainsString('DefaultModel', $renames[0]->message);
    }

    public function testNothingIsReportedWhenNothingIsRenamed(): void
    {
        $json = json_encode(self::document(['Status' => self::STATUS], 'Status'), JSON_THROW_ON_ERROR);
        $report = (new DocumentInspector())->inspect($json);
        self::assertSame([], array_filter($report['diagnostics'], static fn ($d): bool => $d->code === 'renamed_reserved_class'));
    }
}
