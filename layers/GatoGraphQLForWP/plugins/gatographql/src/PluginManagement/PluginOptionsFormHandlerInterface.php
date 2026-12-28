<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\PluginManagement;

interface PluginOptionsFormHandlerInterface
{
    /**
     * Whether this request saves the form of the settings category, either
     * on its own (posted to options.php) or with the changes of other tabs
     * (posted to admin-post.php)
     */
    public function isSavingSettingsCategoryForm(string $settingsCategory): bool;

    /**
     * Whether the values of the settings category stored in this request
     * come from a form, whichever form the request says it is: what to
     * ask before trusting them
     */
    public function isStoringSettingsFromForm(string $settingsCategory): bool;

    /**
     * If we are in options.php, already set the new slugs in the hook,
     * so that the EndpointHandler's `addRewriteEndpoints` (executed on `init`)
     * adds the rewrite with the new slug, which will be persisted on
     * flushing the rewrite rules
     *
     * Hidden input "form-origin" is used to only execute for this plugin,
     * since options.php is used everywhere, including WP core and other plugins.
     * Otherwise, it may thrown an exception!
     */
    public function maybeOverrideValueFromForm(
        mixed $value,
        string $module,
        string $option,
    ): mixed;

    /**
     * Process the "URL path" option values
     */
    public function getURLPathSettingValue(
        string $value,
        string $module,
        string $option
    ): string;

    /**
     * Process the "URL base path" option values
     */
    public function getCPTPermalinkBasePathSettingValue(
        string $value,
        string $module,
        string $option
    ): string;
}
