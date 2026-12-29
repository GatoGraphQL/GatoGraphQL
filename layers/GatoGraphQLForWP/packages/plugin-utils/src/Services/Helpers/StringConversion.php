<?php

declare(strict_types=1);

namespace GatoGraphQL\PluginUtils\Services\Helpers;

use function str_replace;
use function ucwords;
use function lcfirst;

class StringConversion
{
    /**
     * Convert a string with dashes into camelCase mode
     *
     * @see https://stackoverflow.com/a/2792045
     */
    public function dashesToCamelCase(string $string, bool $capitalizeFirstCharacter = false): string
    {
        $str = str_replace('-', '', ucwords($string, '-'));
        if (!$capitalizeFirstCharacter) {
            $str = lcfirst($str);
        }
        return $str;
    }
}
