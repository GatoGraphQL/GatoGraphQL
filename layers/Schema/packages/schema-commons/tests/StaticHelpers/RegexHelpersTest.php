<?php

declare(strict_types=1);

namespace PoPSchema\SchemaCommons\StaticHelpers;

use PHPUnit\Framework\TestCase;

use function restore_error_handler;
use function set_error_handler;

class RegexHelpersTest extends TestCase
{
    /**
     * @dataProvider brokenRegexProvider
     */
    public function testABrokenRegexGetsTheReasonWithoutAWarning(string $regex, string $expectedReason): void
    {
        $warnings = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
            $warnings[] = $errstr;
            return true;
        });
        try {
            $regexError = RegexHelpers::getRegexError($regex);
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $warnings);
        $this->assertNotNull($regexError);
        $this->assertStringContainsString($expectedReason, $regexError);
        $this->assertStringNotContainsString('preg_match()', $regexError);
        $this->assertFalse(RegexHelpers::isValidRegex($regex));
    }

    /**
     * @return array<string,array{0:string,1:string}>
     */
    public static function brokenRegexProvider(): array
    {
        return [
            'No delimiter' => ['hello', 'Delimiter must not be alphanumeric'],
            'No ending delimiter' => ['/hello', 'No ending delimiter'],
            'Unclosed bracket' => ['/^_edit_[/', 'missing terminating ]'],
            'Unknown modifier' => ['/hello/Q', 'Unknown modifier'],
        ];
    }

    /**
     * @dataProvider validRegexProvider
     */
    public function testAValidRegexHasNoError(string $regex): void
    {
        $this->assertNull(RegexHelpers::getRegexError($regex));
        $this->assertTrue(RegexHelpers::isValidRegex($regex));
    }

    /**
     * @return array<string,array{0:string}>
     */
    public static function validRegexProvider(): array
    {
        return [
            'Slashes' => ['/hello/'],
            'Hashes, with modifiers' => ['#^_edit_.*$#iu'],
            'Matching nothing in an empty string' => ['/.+/'],
        ];
    }
}
