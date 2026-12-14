<?php

declare(strict_types=1);

namespace PoPAPI\RESTAPI\Helpers;

use function sprintf;

class HookHelpers
{
    public static function getHookName(string $class): string
    {
        return sprintf(
            '%s:RESTFields',
            $class
        );
    }
}
