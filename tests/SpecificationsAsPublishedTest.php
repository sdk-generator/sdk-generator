<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Tests;

use SDKGenerator\Generator\Parsing\EcmaPattern;
use PHPUnit\Framework\TestCase;

/**
 * What SendGrid, the real contracts of our integrations, write beside a reference or in a schema, and how it is read. Each case here
 * was a document the generator refused, found with `--inspect` on the specifications as published.
 */
final class SpecificationsAsPublishedTest extends TestCase
{
    private const STATUS = ['type' => 'string', 'enum' => ['open', 'closed']];

    // -- ECMA-262 patterns (JSON Schema) are not PCRE ---------------------------------------------------------------------------------------

    public function testAnEcmaUnicodeEscapeIsTranslatedForPcre(): void
    {
        self::assertSame('^[a-z\\x{0080}-\\x{024F}]+$', EcmaPattern::toPcre('^[a-z\\u0080-\\u024F]+$'));
        self::assertSame(1, preg_match('~' . EcmaPattern::toPcre('^[a-z\\u0080-\\u024F]+$') . '~u', 'caf' . "\u{00E9}"));
        self::assertSame(0, preg_match('~' . EcmaPattern::toPcre('^[a-z\\u0080-\\u024F]+$') . '~u', 'cafe1'));
    }

    public function testAnEscapedBackslashBeforeAULetterUIsNotAnEscape(): void
    {
        self::assertSame('^\\\\u0041$', EcmaPattern::toPcre('^\\\\u0041$'));
    }
}
