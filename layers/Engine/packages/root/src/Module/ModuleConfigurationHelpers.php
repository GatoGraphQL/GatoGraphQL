<?php

declare(strict_types=1);

namespace PoP\Root\Module;

use function sprintf;

/**
 * Helpers for the ModuleConfiguration class
 */
class ModuleConfigurationHelpers
{
    public static function getHookName(string $class, string $envVariable): string
    {
        return sprintf(
            '%s:configuration:%s',
            $class,
            $envVariable
        );
    }
}
