<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Generation\PhpExecutableEmitter;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * An enum whose name no other enum takes is at the root of Enums. Enums that would share a name go in a folder of that name,
 * each named after the last words of its owner that tell it apart, at least two of them.
 */
final class EnumFoldersTest extends TestCase
{
    private const string NS = 'Example\\Folders';

    /** @var array<string, string> */
    private static array $files;

    public static function setUpBeforeClass(): void
    {
        $object = static fn (array $properties): array => ['type' => 'object', 'properties' => $properties];
        $document = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Folders API', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.test']],
            'paths' => ['/orders' => ['get' => [
                'operationId' => 'listOrders',
                'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/credit_note']]]]],
            ]]],
            'components' => ['schemas' => [
                'credit_note' => $object([
                    'status' => ['type' => 'string', 'enum' => ['issued', 'void']],
                    'history' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['issued', 'void']]],
                    'role' => ['type' => 'string', 'enum' => ['admin', 'viewer']],
                    'refund' => ['$ref' => '#/components/schemas/payment_flows_card_details_incremental_authorization'],
                    'capture' => ['$ref' => '#/components/schemas/payment_flows_card_details_multicapture'],
                ]),
                'payment_flows_card_details_incremental_authorization' => $object(['status' => ['type' => 'string', 'enum' => ['available', 'unavailable']]]),
                'payment_flows_card_details_multicapture' => $object(['status' => ['type' => 'string', 'enum' => ['available', 'unavailable', 'pending']]]),
            ]],
        ];
        self::$files = (new PhpExecutableEmitter(self::NS, 'example/folders'))->emit(
            (new SpecificationNormalizer())->fromJson(json_encode($document, JSON_THROW_ON_ERROR)),
        );
    }

    public function testANameOnlyOneEnumTakesStaysAtTheRoot(): void
    {
        self::assertArrayHasKey('src/Enums/RoleEnum.php', self::$files);
    }

    public function testEnumsThatShareANameGoInAFolderNamedAfterTheirOwner(): void
    {
        $enums = array_values(array_filter(array_keys(self::$files), static fn (string $path): bool => str_starts_with($path, 'src/Enums/')));
        sort($enums);
        self::assertSame([
            'src/Enums/RoleEnum.php',
            'src/Enums/Status/CreditNoteEnum.php',
            'src/Enums/Status/DetailsMulticaptureEnum.php',
            'src/Enums/Status/IncrementalAuthorizationEnum.php',
        ], $enums);
        $enum = self::$files['src/Enums/Status/CreditNoteEnum.php'];
        self::assertStringContainsString("namespace Example\\Folders\\Enums\\Status;\n", $enum);
        self::assertStringContainsString('enum CreditNoteEnum: string', $enum);
        self::assertStringContainsString('\\Example\\Folders\\Enums\\Status\\CreditNoteEnum $status', self::$files['src/DTOs/CreditNote.php']);
    }

    public function testAListOfOneIsInTheSameFolder(): void
    {
        $list = self::$files['src/Collections/Status/CreditNoteEnumArray.php'];
        self::assertStringContainsString("namespace Example\\Folders\\Collections\\Status;\n", $list);
        self::assertStringContainsString('final class CreditNoteEnumArray extends \\TypedArray\\TypedArray', $list);
        self::assertStringContainsString('\\Example\\Folders\\Collections\\Status\\CreditNoteEnumArray $history', self::$files['src/DTOs/CreditNote.php']);
    }

    public function testTheSdkLoadsAndReadsThem(): void
    {
        $directory = sys_get_temp_dir() . '/enum-folders-' . bin2hex(random_bytes(6));
        foreach (self::$files as $path => $content) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $content);
        }
        $loader = static function (string $class) use ($directory): void {
            if (str_starts_with($class, self::NS . '\\') && is_file($file = "$directory/src/" . str_replace('\\', '/', substr($class, strlen(self::NS) + 1)) . '.php')) {
                require $file;
            }
        };
        spl_autoload_register($loader);
        try {
            $class = self::NS . '\\DTOs\\CreditNote';
            $note = new $class((object) ['status' => 'void', 'history' => ['issued', 'void'], 'refund' => (object) ['status' => 'available']]);
            self::assertSame(\Example\Folders\Enums\Status\CreditNoteEnum::Void_, $note->status);
            self::assertSame([\Example\Folders\Enums\Status\CreditNoteEnum::Issued, \Example\Folders\Enums\Status\CreditNoteEnum::Void_], $note->history->getArrayCopy());
            self::assertSame(\Example\Folders\Enums\Status\IncrementalAuthorizationEnum::Available, $note->refund->status);
        } finally {
            spl_autoload_unregister($loader);
        }
    }
}
