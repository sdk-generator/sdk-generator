<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Generator\Parsing\SpecificationNormalizer;
use SDKGenerator\Generator\Tests\Support\FixtureClient;
use SDKRuntime\Models\ValidationException;

final class AnnotatedObjectReferenceTest extends TestCase
{
    public function testDescriptionOnlyBranchesPreserveObjectTypesAndDirectionalFields(): void
    {
        $payment = ['$ref' => '#/components/schemas/Payment'];
        $contract = (new SpecificationNormalizer())->fromDocument([
            'openapi' => '3.1.0', 'info' => ['title' => 'Payments', 'version' => '1'],
            'components' => ['schemas' => [
                'Payment' => ['type' => 'object', 'required' => ['id', 'amount'], 'properties' => [
                    'id' => ['type' => 'string', 'readOnly' => true],
                    'secret' => ['type' => 'string', 'writeOnly' => true],
                    'amount' => ['type' => 'integer', 'minimum' => 1],
                ]],
                'Capture' => ['type' => 'object', 'properties' => [
                    'payment' => ['allOf' => [$payment, ['description' => 'Captured payment.']]],
                    'original' => ['readOnly' => true, 'allOf' => [['description' => 'Source.'], $payment]],
                ]],
            ]],
            'paths' => ['/captures' => ['get' => ['responses' => [
                200 => ['description' => 'OK', 'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Capture'],
                ]]],
            ]]]],
        ]);
        FixtureClient::load($contract, 'Example\Annotated');
        $item = (object) ['id' => 'p1', 'secret' => 'ignored', 'amount' => 2];
        $capture = \Example\Annotated\DTOs\Capture::hydrate((object) ['payment' => $item, 'original' => $item]);
        self::assertInstanceOf(\Example\Annotated\DTOs\Payment::class, $capture->payment);
        self::assertSame('p1', $capture->original->id);
        self::assertFalse(isset($capture->payment->secret));
        $capture->payment->secret = 'send';
        self::assertEquals((object) ['payment' => (object) ['amount' => 2, 'secret' => 'send']], $capture->payload());

        $capture->payment->amount = 0;
        $this->expectException(ValidationException::class);
        $capture->payload();
    }
}
