<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use function get_included_files;
use function is_string;
use function sanitize_text_field;
use function str_ends_with;
use function str_replace;

/**
 * What the request does in options.php. It decides who can save the
 * settings, so it reads the request exactly as WordPress does.
 */
class OptionsScreenHelpers
{
    private const OPTIONS_SCREEN = 'options.php';

    /**
     * WordPress guesses $pagenow from the URL, which can name another
     * screen, so also look at the files that PHP is running
     */
    public static function isOptionsScreen(): bool
    {
        global $pagenow;
        return self::runsOptionsScreen(is_string($pagenow) ? $pagenow : '', get_included_files());
    }

    /**
     * @param string[] $includedFiles
     */
    public static function runsOptionsScreen(string $currentPage, array $includedFiles): bool
    {
        if ($currentPage === self::OPTIONS_SCREEN) {
            return true;
        }
        foreach ($includedFiles as $includedFile) {
            if (str_ends_with(str_replace('\\', '/', $includedFile), '/wp-admin/' . self::OPTIONS_SCREEN)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Without this action, options.php shows all the options of the
     * site. App::request and App::query clean the values differently, and
     * also read the body of a PUT request, so don't use them here.
     */
    public static function isSavingOptions(): bool
    {
        // phpcs:disable SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable, Generic.PHP.DisallowRequestSuperglobal, WordPress.Security.NonceVerification
        $action = $_REQUEST['action'] ?? null;
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && is_string($action)
            && sanitize_text_field($action) === 'update';
        // phpcs:enable
    }
}
