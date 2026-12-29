<?php

declare(strict_types=1);

namespace PoPSchema\SchemaCommons\StaticHelpers;

use function array_key_exists;
use function preg_last_error;
use function preg_last_error_msg;
use function preg_match;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;

class RegexHelpers
{
    /** @var array<string,string|null> */
    private static array $regexErrors = [];

    /**
     * Why PHP cannot use the regex (eg: "No ending delimiter '/' found"),
     * or `null` when it can.
     *
     * The regex is tried once on an empty string, catching the warning that
     * PHP raises for a regex it cannot compile, so it reaches no log, and
     * keeping its message, as `preg_last_error_msg()` gives only "Internal
     * error" for it.
     */
    public static function getRegexError(string $regex): ?string
    {
        if (array_key_exists($regex, self::$regexErrors)) {
            return self::$regexErrors[$regex];
        }
        $warning = null;
        set_error_handler(static function (int $errno, string $errstr) use (&$warning): bool {
            $warning = $errstr;
            return true;
        });
        try {
            $result = preg_match($regex, '');
        } finally {
            restore_error_handler();
        }
        if ($result !== false && preg_last_error() === PREG_NO_ERROR) {
            return self::$regexErrors[$regex] = null;
        }
        $regexError = $warning !== null
            ? (preg_replace('/^preg_match\(\):\s*/', '', $warning) ?? $warning)
            : preg_last_error_msg();
        return self::$regexErrors[$regex] = $regexError;
    }

    public static function isValidRegex(string $regex): bool
    {
        return self::getRegexError($regex) === null;
    }
}
