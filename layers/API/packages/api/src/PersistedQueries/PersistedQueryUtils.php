<?php

declare(strict_types=1);

namespace PoPAPI\API\PersistedQueries;

use function preg_replace;
use function trim;

class PersistedQueryUtils
{
    /**
     * Trim, and remove tabs and new lines
     */
    public static function removeWhitespaces(string $fragmentResolution): string
    {
        /** @var string */
        return preg_replace('/[ ]{2,}|[\t]|[\n]/', '', trim($fragmentResolution));
    }
}
