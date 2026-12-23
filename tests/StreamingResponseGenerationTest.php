<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\StreamingSupport;
use PHPUnit\Framework\TestCase;

/** A response that declares a streaming media type becomes a lazy \Generator instead of one decoded value. */
final class StreamingResponseGenerationTest extends TestCase
{
    private static int $loaded = 0;

    public function testEncodingLookupIgnoresCaseAndParameters(): void
    {
        self::assertSame('sse', StreamingSupport::encoding('Text/Event-Stream; charset=utf-8'));
        self::assertSame('jsonl', StreamingSupport::encoding('application/x-ndjson'));
        self::assertNull(StreamingSupport::encoding('application/json'));
        self::assertNull(StreamingSupport::encoding(null));
    }
}
