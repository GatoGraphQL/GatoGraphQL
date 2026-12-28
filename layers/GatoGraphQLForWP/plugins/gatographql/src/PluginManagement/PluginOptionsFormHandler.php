<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\PluginManagement;

use GatoGraphQL\GatoGraphQL\Facades\Registries\SystemModuleRegistryFacade;
use GatoGraphQL\GatoGraphQL\Facades\Registries\SystemSettingsCategoryRegistryFacade;
use GatoGraphQL\GatoGraphQL\PluginSkeleton\PluginLifecycleHooks;
use GatoGraphQL\GatoGraphQL\Services\MenuPages\SettingsMenuPage;
use GatoGraphQL\GatoGraphQL\Settings\SettingsNormalizerInterface;
use GatoGraphQL\GatoGraphQL\StaticHelpers\OptionsScreenHelpers;
use PoPAPI\APIEndpoints\EndpointUtils;
use PoP\Root\App;
use PoP\Root\Facades\Instances\InstanceManagerFacade;
use PoP\Root\Facades\Instances\SystemInstanceManagerFacade;

use function current_user_can;
use function did_action;
use function function_exists;
use function in_array;
use function is_array;
use function trim;

/**
 * Helper class with functions to set the configuration in PoP components.
 */
class PluginOptionsFormHandler implements PluginOptionsFormHandlerInterface
{
    /**
     * Cache the options after normalizing them
     *
     * @var array<string,array<string,array<string,mixed>|null>>
     */
    protected array $normalizedModuleOptionValuesCache = [];

    /**
     * Modules whose submitted values are being resolved right now
     *
     * @var array<string,true>
     */
    protected array $overridingValueFromFormModules = [];

    /**
     * Get the values from the form submitted to options.php, and normalize them
     *
     * @return array<string,mixed>
     */
    protected function getNormalizedModuleOptionValues(
        string $settingsCategory,
        string $module,
    ): array {
        if (($this->normalizedModuleOptionValuesCache[$settingsCategory][$module] ?? null) === null) {
            /**
             * Once the Application container has booted (eg: on a "Save all
             * changes" request, which runs on "admin_post"), normalize with
             * it: the settings of some modules depend on services that only
             * the Application container has (eg: the AI translation
             * extensions print the prompt placeholders, and the meta modules
             * print the types with meta). Before then (eg: while the plugin
             * configures itself), only the System container is available.
             */
            $instanceManager = did_action(PluginLifecycleHooks::BOOT_EXTENSION) > 0
                ? InstanceManagerFacade::getInstance()
                : SystemInstanceManagerFacade::getInstance();
            /** @var SettingsNormalizerInterface */
            $settingsNormalizer = $instanceManager->getInstance(SettingsNormalizerInterface::class);

            // Obtain the values from the POST and normalize them
            $value = $this->getSubmittedFormOptionValues($settingsCategory);

            /**
             * Important: call normalizeSettingsByModule instead of normalizeSettingsByCategory,
             * because there are settings that depend on other services, which are not initialized
             * in the system service.
             *
             * For instance, module SCHEMA_CONFIGURATION requires service
             * GraphQLSchemaConfigurationCustomPostType.
             *
             * If calling normalizeSettingsByCategory, this other module would
             * also be normalized, attempting to initialize these services,
             * and throwing an error.
             *
             * But just normalizing the modules that use `getURLPathSettingValue` and
             * `getCPTPermalinkBasePathSettingValue` (eg: GraphiQL client path, etc),
             * these ones currently have no other dependencies, and they do not fail.
             */
            $this->normalizedModuleOptionValuesCache[$settingsCategory][$module] = $settingsNormalizer->normalizeSettingsByModule($value, $module);
        }
        return $this->normalizedModuleOptionValuesCache[$settingsCategory][$module];
    }

    /**
     * Obtain the values from the POST
     *
     * @return array<string,mixed>
     */
    protected function getSubmittedFormOptionValues(
        string $settingsCategory,
    ): array {
        $settingsCategoryRegistry = SystemSettingsCategoryRegistryFacade::getInstance();
        $settingsCategoryResolver = $settingsCategoryRegistry->getSettingsCategoryResolver($settingsCategory);
        $optionsFormName = $settingsCategoryResolver->getOptionsFormName($settingsCategory);
        $submittedFormOptionValues = App::getRequest()->request->all();
        return $submittedFormOptionValues[$optionsFormName] ?? [];
    }

    /**
     * If we are in options.php, already set the new slugs in the hook,
     * so that the EndpointHandler's `addRewriteEndpoints` (executed on `init`)
     * adds the rewrite with the new slug, which will be persisted on
     * flushing the rewrite rules
     *
     * Hidden input "form-origin" is used to only execute for this plugin,
     * since options.php is used everywhere, including WP core and other plugins.
     * Otherwise, it may thrown an exception!
     *
     * Resolving the submitted values builds the module's settings, and
     * building them may read a submitted value of that same module again
     * (eg: a description that depends on another option, or a default
     * value). That nested read gets the value passed in (so the caller
     * falls back to the stored setting), as otherwise it would resolve
     * the module again, recursing until PHP segfaults.
     */
    public function maybeOverrideValueFromForm(
        mixed $value,
        string $module,
        string $option,
    ): mixed {
        if (isset($this->overridingValueFromFormModules[$module])) {
            return $value;
        }
        $this->overridingValueFromFormModules[$module] = true;
        try {
            return $this->doMaybeOverrideValueFromForm($value, $module, $option);
        } finally {
            unset($this->overridingValueFromFormModules[$module]);
        }
    }

    protected function doMaybeOverrideValueFromForm(
        mixed $value,
        string $module,
        string $option,
    ): mixed {
        if (!$this->checkIsExpectedSubmittedForm($module, $option)) {
            return $value;
        }

        return $this->doOverrideValueFromForm($value, $module, $option);
    }

    protected function checkIsExpectedSubmittedForm(string $module, string $option): bool
    {
        global $pagenow;
        if ($pagenow !== 'options.php' && $pagenow !== 'admin-post.php') {
            return false;
        }
        /**
         * Whoever can't manage the site's options may submit a value
         * they are not allowed to change, so use the stored one
         */
        if (!function_exists('wp_get_current_user') || !current_user_can('manage_options')) {
            return false;
        }
        $moduleResolver = SystemModuleRegistryFacade::getInstance()->getModuleResolver($module);
        return $this->isSavingSettingsCategoryForm($moduleResolver->getSettingsCategory($module));
    }

    /**
     * The form is posted to options.php to save a single tab, or
     * to admin-post.php to save the changes of several tabs at once
     */
    public function isSavingSettingsCategoryForm(string $settingsCategory): bool
    {
        global $pagenow;
        if ($pagenow !== 'options.php' && $pagenow !== 'admin-post.php') {
            return false;
        }
        $optionsFormName = SystemSettingsCategoryRegistryFacade::getInstance()->getSettingsCategoryResolver($settingsCategory)->getOptionsFormName($settingsCategory);
        if ($pagenow === 'admin-post.php') {
            $saveAll = App::request(SettingsMenuPage::SAVE_ALL);
            $tabs = is_array($saveAll) ? ($saveAll[SettingsMenuPage::SAVE_ALL_TABS] ?? []) : [];
            return is_array($tabs) && in_array($optionsFormName, $tabs, true);
        }
        $formOrigin = App::request(SettingsMenuPage::FORM_ORIGIN);
        return $formOrigin === $optionsFormName;
    }

    /**
     * options.php stores the options by their "option_page", so the
     * input "form-origin" can be missing, or name another form
     */
    public function isStoringSettingsFromForm(string $settingsCategory): bool
    {
        return OptionsScreenHelpers::isOptionsScreen() || $this->isSavingSettingsCategoryForm($settingsCategory);
    }

    protected function doOverrideValueFromForm(
        mixed $value,
        string $module,
        string $option,
    ): mixed {
        $moduleRegistry = SystemModuleRegistryFacade::getInstance();
        $moduleResolver = $moduleRegistry->getModuleResolver($module);
        $settingsCategory = $moduleResolver->getSettingsCategory($module);

        $moduleOptionValues = $this->getNormalizedModuleOptionValues(
            $settingsCategory,
            $module,
        );

        // Return the specific value to this module/option
        $optionName = $moduleResolver->getSettingOptionName($module, $option);
        return $moduleOptionValues[$optionName] ?? $value;
    }

    /**
     * Process the "URL path" option values
     */
    public function getURLPathSettingValue(
        string $value,
        string $module,
        string $option
    ): string {
        // If we are on options.php, use the value submitted to the form,
        // so it's updated before doing `add_rewrite_endpoint` and `flush_rewrite_rules`
        $value = $this->maybeOverrideValueFromForm($value, $module, $option);

        // Make sure the path has a "/" on both ends
        return EndpointUtils::slashURI($value);
    }

    /**
     * Process the "URL base path" option values
     */
    public function getCPTPermalinkBasePathSettingValue(
        string $value,
        string $module,
        string $option
    ): string {
        // If we are on options.php, use the value submitted to the form,
        // so it's updated before doing `add_rewrite_endpoint` and `flush_rewrite_rules`
        $value = $this->maybeOverrideValueFromForm($value, $module, $option);

        // Make sure the path does not have "/" on either end
        return trim($value, '/');
    }
}
