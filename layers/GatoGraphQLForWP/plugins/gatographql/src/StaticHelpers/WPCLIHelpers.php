<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use function defined;
use function constant;
use function class_exists;

class WPCLIHelpers
{
    public static function isWPCLIActive(): bool
    {
        return defined('WP_CLI') && constant('WP_CLI') && class_exists('WP_CLI');
    }
}
