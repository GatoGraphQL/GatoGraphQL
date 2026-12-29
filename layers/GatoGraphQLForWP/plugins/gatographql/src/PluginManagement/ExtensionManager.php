<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\PluginManagement;

use GatoGraphQL\ExternalDependencyWrappers\Composer\Semver\SemverWrapper;
use GatoGraphQL\GatoGraphQL\Constants\ExtensionDataOptions;
use GatoGraphQL\GatoGraphQL\Constants\HTMLCodes;
use GatoGraphQL\GatoGraphQL\Exception\ExtensionNotRegisteredException;
use GatoGraphQL\GatoGraphQL\Exception\ModuleNotExistsException;
use GatoGraphQL\GatoGraphQL\Facades\Registries\ModuleRegistryFacade;
use GatoGraphQL\GatoGraphQL\Facades\Registries\SettingsCategoryRegistryFacade;
use GatoGraphQL\GatoGraphQL\Marketplace\Enums\LicenseStatus;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\PluginManagementFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ObjectModels\ActiveLicenseCommercialExtensionData;
use GatoGraphQL\GatoGraphQL\PluginApp;
use GatoGraphQL\GatoGraphQL\PluginSkeleton\BundleExtensionInterface;
use GatoGraphQL\GatoGraphQL\PluginSkeleton\ExtensionInterface;
use GatoGraphQL\GatoGraphQL\PluginStaticModuleConfiguration;
use GatoGraphQL\GatoGraphQL\Services\MenuPages\SettingsMenuPage;
use GatoGraphQL\GatoGraphQL\SettingsCategoryResolvers\SettingsCategoryResolver;
use GatoGraphQL\GatoGraphQL\StaticHelpers\AdminHelpers;
use GatoGraphQL\GatoGraphQL\StaticHelpers\LicenseProductHelpers;
use GatoGraphQL\GatoGraphQL\StaticHelpers\PluginVersionHelpers;
use GatoGraphQL\GatoGraphQL\StaticHelpers\SettingsHelpers;
use PoP\Root\Facades\Instances\InstanceManagerFacade;

use function plugin_basename;
use function sprintf;
use function __;
use function get_class;
use function array_merge;
use function dirname;
use function in_array;
use function add_action;
use function printf;
use function array_map;
use function strcasecmp;
use function strcmp;
use function uksort;

class ExtensionManager extends AbstractPluginManager
{
    /** @var string[] */
    private array $inactiveExtensionDependedUponPluginFiles = [];

    /** @var string[] */
    private array $inactiveExtensionDependedUponThemeSlugs = [];

    /** @var array<string,BundleExtensionInterface> */
    private array $bundledExtensionClassBundlingExtensionClasses = [];

    /** @var array<string,ActiveLicenseCommercialExtensionData> Extension Slug => ActiveLicenseCommercialExtensionData */
    private array $nonActivatedLicenseCommercialExtensionSlugDataEntries = [];

    /** @var array<string,ActiveLicenseCommercialExtensionData> Extension Slug => ActiveLicenseCommercialExtensionData */
    private array $activatedLicenseCommercialExtensionSlugDataEntries = [];

    /** @var array<string,string>|null Extension Slug => Extension Product Name */
    private ?array $commercialExtensionSlugProductNames = null;

    /**
     * Have the extensions organized by their class
     *
     * @var array<class-string<ExtensionInterface>,ExtensionInterface>
     */
    private array $extensionClassInstances = [];

    /**
     * Have the extensions organized by their baseName
     *
     * @var array<string,ExtensionInterface>
     */
    private array $extensionBaseNameInstances = [];

    /**
     * Extensions, organized under their name.
     *
     * @return array<string,ExtensionInterface>
     */
    public function getExtensions(): array
    {
        return $this->extensionBaseNameInstances;
    }

    /**
     * @param class-string<ExtensionInterface> $extensionClass
     */
    public function getExtension(string $extensionClass): ExtensionInterface
    {
        if (!isset($this->extensionClassInstances[$extensionClass])) {
            throw new ExtensionNotRegisteredException(
                sprintf(
                    __('The extension with class \'%s\' has not been registered yet', 'gatographql'),
                    $extensionClass
                )
            );
        }
        return $this->extensionClassInstances[$extensionClass];
    }

    public function register(ExtensionInterface $extension): ExtensionInterface
    {
        $extensionClass = get_class($extension);
        $this->extensionClassInstances[$extensionClass] = $extension;
        $this->extensionBaseNameInstances[$extension->getPluginBaseName()] = $extension;
        return $extension;
    }

    public function registerBundle(BundleExtensionInterface $bundleExtension): ExtensionInterface
    {
        $extension = $this->register($bundleExtension);

        /**
         * Register the bundled Extensions:
         *
         *   We must indicate that all the contained Extensions are in a Bundle,
         *   as to let them decide if to enable some functionality or not
         *   (eg: show an error if a required 3rd-party plugin is not active,
         *   or enable a module or not.)
         */
        $bundledExtensionClasses = $bundleExtension->getBundledExtensionClasses();
        foreach ($bundledExtensionClasses as $bundledExtensionClass) {
            $this->bundledExtensionClassBundlingExtensionClasses[$bundledExtensionClass] = $bundleExtension;
        }

        return $extension;
    }

    /**
     * Validate that the extension can be registered:
     *
     * 1. It hasn't been registered yet (eg: the plugin is not duplicated)
     * 2. The required version of the main plugin is the one installed
     *
     * If the assertion fails, it prints an error on the WP admin and returns false
     *
     * @param string $mainPluginVersionConstraint the semver version constraint required for the plugin (eg: "^1.0" means >=1.0.0 and <2.0.0)
     * @return bool `true` if the extension can be registered, `false` otherwise
     *
     * @see https://getcomposer.org/doc/articles/versions.md#versions-and-constraints
     */
    public function assertIsValid(
        string $extensionClass,
        string $extensionVersion,
        string $extensionName,
        string $mainPluginVersionConstraint,
    ): bool {
        // Validate that the extension is not registered yet.
        if (isset($this->extensionClassInstances[$extensionClass])) {
            /**
             * Check if the installed and new versions are the same.
             * In that case, it may be that the Extension and a
             * Bundle containing that same Extension are installed. In that
             * case, just ignore the error message, and do nothing.
             */
            $installedExtensionVersion = $this->extensionClassInstances[$extensionClass]->getPluginVersion();
            if ($installedExtensionVersion !== $extensionVersion) {
                $errorMessage = sprintf(
                    /*\__(*/                    'Extension <strong>%s</strong> is already installed with version <code>%s</code>, so version <code>%s</code> has not been loaded. Please deactivate all versions, remove the older version, and activate again the latest version of the plugin.'/*, 'gatographql')*/,
                    $extensionName,
                    $installedExtensionVersion,
                    $extensionVersion,
                );
                $this->printAdminNoticeErrorMessage($errorMessage);
            }
            return false;
        }

        /**
         * Validate that the required version of the Gato GraphQL for WP plugin is installed.
         */
        $mainPlugin = PluginApp::getMainPluginManager()->getPlugin();
        $mainPluginVersion = $mainPlugin->getPluginVersion();
        if (
            !SemverWrapper::satisfies(
                $mainPluginVersion,
                $mainPluginVersionConstraint
            )
        ) {
            $this->printAdminNoticeErrorMessage(
                sprintf(
                    /*\__(*/                    'Plugin <strong>%1$s</strong> requires <strong>%2$s</strong> to satisfy version constraint <code>%3$s</code>, but the current version <code>%4$s</code> does not. The plugin has not been loaded.<br/>(If you have just updated <strong>%2$s</strong>, notice that the corresponding version for <strong>%1$s</strong> will be already available; please <a href="%5$s" target="_blank">download it%6$s</a> and install it.)'/*, 'gatographql')*/,
                    $extensionName,
                    $mainPlugin->getPluginName(),
                    $mainPluginVersionConstraint,
                    $mainPlugin->getPluginVersion(),
                    'https://store.gatoplugins.com/account',
                    HTMLCodes::OPEN_IN_NEW_WINDOW,
                )
            );
            return false;
        }

        return true;
    }

    /**
     * Validate that the depended-upon extension has the required
     * version constraint.
     *
     * Eg: "Access Control Visitor IP" v9.0.0 will require
     * "Access Control" with constraint "~9.0.0"
     *
     * @param string $dependedUponExtensionVersionConstraint the semver version constraint required for the plugin (eg: "^1.0" means >=1.0.0 and <2.0.0)
     * @param class-string<ExtensionInterface> $dependedUponExtensionClass
     * @return bool `true` if the extension can be registered, `false` otherwise
     *
     * @see https://getcomposer.org/doc/articles/versions.md#versions-and-constraints
     */
    public function assertDependedUponExtensionIsValid(
        string $extensionName,
        string $dependedUponExtensionClass,
        string $dependedUponExtensionVersionConstraint,
    ): bool {
        // Validate that the depended-upon extension has been registered.
        if (!isset($this->extensionClassInstances[$dependedUponExtensionClass])) {
            $this->printAdminNoticeErrorMessage(
                sprintf(
                    /*\__(*/                    'Extension <strong>%1$s</strong> depends on extension with class <strong>%2$s</strong> to be installed and active, but it is not. The extension has not been loaded.'/*, 'gatographql')*/,
                    $extensionName,
                    $dependedUponExtensionClass,
                )
            );
            return false;
        }

        /**
         * Validate that the required version of the depended-upon extension is installed.
         */
        $dependedUponExtension = $this->getExtension($dependedUponExtensionClass);
        $dependedUponExtensionVersion = $dependedUponExtension->getPluginVersion();
        if (
            !SemverWrapper::satisfies(
                $dependedUponExtensionVersion,
                $dependedUponExtensionVersionConstraint
            )
        ) {
            $this->printAdminNoticeErrorMessage(
                sprintf(
                    /*\__(*/                    'Extension <strong>%1$s</strong> requires <strong>%2$s</strong> to satisfy version constraint <code>%3$s</code>, but the current version <code>%4$s</code> does not. The extension has not been loaded.'/*, 'gatographql')*/,
                    $extensionName,
                    $dependedUponExtension->getPluginName(),
                    $dependedUponExtensionVersionConstraint,
                    $dependedUponExtension->getPluginVersion(),
                )
            );
            return false;
        }

        return true;
    }

    /**
     * Validate that if the main plugin is "-dev", then the extension also is.
     * This is useful to issue licenses for the Marketplace by testing/production,
     * and validate that the corresponding extension is installed.
     */
    public function assertIsSameEnvironmentAsMainPlugin(
        string $extensionClass,
        string $extensionVersion,
        ?string $extensionName = null,
    ): bool {
        /**
         * Validate that the required version of the Gato GraphQL for WP plugin is installed.
         */
        $mainPlugin = PluginApp::getMainPluginManager()->getPlugin();
        $mainPluginVersion = $mainPlugin->getPluginVersion();

        $errorMessagePlaceholder = 'Plugin <strong>%s</strong> is on "%s" mode, but Extension <strong>%s</strong> is on "%s" mode. They must both be the same. The extension has not been loaded.';
        if (PluginVersionHelpers::isDevelopmentVersion($mainPluginVersion) && !PluginVersionHelpers::isDevelopmentVersion($extensionVersion)) {
            $this->printAdminNoticeErrorMessage(
                sprintf(
                    $errorMessagePlaceholder,
                    $mainPlugin->getPluginName(),
                    'development',
                    $extensionName ?? $extensionClass,
                    'production',
                )
            );
            return false;
        }
        if (!PluginVersionHelpers::isDevelopmentVersion($mainPluginVersion) && PluginVersionHelpers::isDevelopmentVersion($extensionVersion)) {
            $this->printAdminNoticeErrorMessage(
                sprintf(
                    $errorMessagePlaceholder,
                    $mainPlugin->getPluginName(),
                    'production',
                    $extensionName ?? $extensionClass,
                    'development',
                )
            );
            return false;
        }

        return true;
    }

    /**
     * Register the depended-upon plugin main file(s), so that
     * when the plugin is activated, the container is regenerated
     *
     * @param string[] $inactiveExtensionDependedUponPluginFiles
     */
    public function registerInactiveExtensionDependedUponPluginFiles(array $inactiveExtensionDependedUponPluginFiles): void
    {
        $this->inactiveExtensionDependedUponPluginFiles = array_merge(
            $this->inactiveExtensionDependedUponPluginFiles,
            $inactiveExtensionDependedUponPluginFiles
        );
    }

    /**
     * Plugin main files that need to be activated in order
     * for some Gato GraphQL extension to become active.
     *
     * @return string[]
     */
    public function getInactiveExtensionsDependedUponPluginFiles(): array
    {
        return $this->inactiveExtensionDependedUponPluginFiles;
    }

    /**
     * Register the depended-upon theme main file(s), so that
     * when the theme is activated, the container is regenerated
     *
     * @param string[] $inactiveExtensionDependedUponThemeSlugs
     */
    public function registerInactiveExtensionDependedUponThemeFiles(array $inactiveExtensionDependedUponThemeSlugs): void
    {
        $this->inactiveExtensionDependedUponThemeSlugs = array_merge(
            $this->inactiveExtensionDependedUponThemeSlugs,
            $inactiveExtensionDependedUponThemeSlugs
        );
    }

    /**
     * Theme theme slugs that need to be activated in order
     * for some Gato GraphQL extension to become active.
     *
     * @return string[]
     */
    public function getInactiveExtensionsDependedUponThemeSlugs(): array
    {
        return $this->inactiveExtensionDependedUponThemeSlugs;
    }

    public function isExtensionBundled(string $extensionClass): bool
    {
        return $this->getBundlingExtension($extensionClass) !== null;
    }

    public function getBundlingExtension(string $extensionClass): ?BundleExtensionInterface
    {
        return $this->bundledExtensionClassBundlingExtensionClasses[$extensionClass] ?? null;
    }

    /**
     * The bundle the extension is installed with, or the extension itself
     * when it is installed standalone: the plugin whose file, version and
     * base name are those of the installed extension.
     *
     * @param class-string<ExtensionInterface> $extensionClass
     */
    public function getBundlingOrStandaloneExtension(string $extensionClass): ExtensionInterface
    {
        return $this->getBundlingExtension($extensionClass) ?? $this->getExtension($extensionClass);
    }

    /**
     * Validate that the license for the commercial extension
     * has been activated.
     *
     * If it has not, also mark the Extension as "inactivated",
     * to show a message to the admin.
     *
     * Please notice that it receives the $extensionProductName,
     * which is EXACTLY the same name as registered in the
     * Gato Shop. This name is used as an identifier, to
     * validate that the license key belongs to the right extension.
     *
     * @param string $extensionProductName The EXACT name as the product is stored in the Gato Shop (i.e. in the Marketplace Provider's system)
     * @param array<string,mixed> $options
     */
    public function assertCommercialLicenseHasBeenActivated(
        string $extensionFile,
        string $extensionProductName,
        string $extensionName,
        string $extensionVersion,
        array $options = [],
    ): bool {
        $extensionBaseName = plugin_basename($extensionFile);
        $extensionSlug = dirname($extensionBaseName);

        $extensionData = new ActiveLicenseCommercialExtensionData(
            $extensionProductName,
            $extensionName,
            $extensionSlug,
            $extensionBaseName,
            $extensionVersion,
            $options[ExtensionDataOptions::CHANGELOG_URL] ?? '',
            $options[ExtensionDataOptions::HOMEPAGE_URL] ?? '',
            $options[ExtensionDataOptions::MARKETPLACE_PRODUCT_IDS] ?? [],
        );

        $isLicenseNeeded = $options[ExtensionDataOptions::IS_LICENSE_NEEDED] ?? true;

        /**
         * Retrieve from the DB which licenses have been activated,
         * and check if this extension is in it
         */
        $commercialExtensionActivatedLicenseObjectProperties = SettingsHelpers::getCommercialExtensionActivatedLicenseObjectProperties();
        if (!isset($commercialExtensionActivatedLicenseObjectProperties[$extensionSlug])) {
            if ($isLicenseNeeded) {
                $this->showAdminWarningNotice($extensionName);
            }
            $this->nonActivatedLicenseCommercialExtensionSlugDataEntries[$extensionSlug] = $extensionData;
            return false;
        }

        $extensionCommercialExtensionActivatedLicenseObjectProperties = $commercialExtensionActivatedLicenseObjectProperties[$extensionSlug];

        /**
         * Check that the license status is valid to use the plugin:
         *
         * - Active: Plugin has been activated, is currently within subscription period
         * - Expired: Subscription has expired, but users can keep using the plugin
         *
         * Notice: With LemonSqueezy as the Marketplace provider, this code will
         * in practice never be invoked, as both the "invalid" and "disabled" status
         * will also produce an "error" in the response, and so the entry will not
         * be stored in the DB. But keep this code for if the Marketplace Provider
         * is ever replaced.
         */
        if (
            !in_array($extensionCommercialExtensionActivatedLicenseObjectProperties->status, [
            LicenseStatus::ACTIVE,
            LicenseStatus::EXPIRED,
            ])
        ) {
            $this->showAdminWarningNotice(
                $extensionName,
                'invalid',
            );
            $this->nonActivatedLicenseCommercialExtensionSlugDataEntries[$extensionSlug] = $extensionData;
            return false;
        }

        /**
         * Make sure the activated plugin is the corresponding one to the license.
         */
        if (
            !LicenseProductHelpers::doesLicenseBelongToExtension(
                $extensionCommercialExtensionActivatedLicenseObjectProperties->productName,
                $extensionCommercialExtensionActivatedLicenseObjectProperties->productID,
                $extensionProductName,
                $extensionData->marketplaceProductIDs,
            )
        ) {
            $this->showAdminWarningNotice(
                $extensionName,
                'unmatching',
            );
            $this->nonActivatedLicenseCommercialExtensionSlugDataEntries[$extensionSlug] = $extensionData;
            return false;
        }

        // Everything is good!
        $this->activatedLicenseCommercialExtensionSlugDataEntries[$extensionSlug] = $extensionData;
        return true;
    }

    /**
     * Unless we are in the Settings page, show a warning about activating the extension
     */
    protected function showAdminWarningNotice(
        string $extensionName,
        ?string $messagePlaceholderCode = null,
    ): void {
        add_action('admin_notices', function () use ($extensionName, $messagePlaceholderCode) {
            /**
             * If "admin_notices" is invoked before the plugin is initialized
             * (eg: when activating WooCommerce for first time, so it goes to
             * its wizard, and the license key for an extension is missing),
             * then the module will not exist.
             *
             * Catch it, and default to a predefined string.
             */
            try {
                $messagePlaceholder = match ($messagePlaceholderCode) {
                    'invalid' => __('The license is invalid. Please <a href="%s">enter a new license key in %s</a> to enable it', 'gatographql'),
                    'unmatching' => __('The provided license key belongs to a different extension. Please <a href="%s">enter the right license key in %s</a> to enable it', 'gatographql'),
                    default => __('Please <a href="%s">enter the license key in %s</a> to enable it', 'gatographql')
                };

                $moduleRegistry = ModuleRegistryFacade::getInstance();
                $settingsCategoryRegistry = SettingsCategoryRegistryFacade::getInstance();
                $activateExtensionsModule = PluginManagementFunctionalityModuleResolver::ACTIVATE_EXTENSIONS;
                $pluginManagementSettingsCategory = SettingsCategoryResolver::PLUGIN_MANAGEMENT;
                $activateExtensionsModuleResolver = $moduleRegistry->getModuleResolver($activateExtensionsModule);
                $instanceManager = InstanceManagerFacade::getInstance();
                /** @var SettingsMenuPage */
                $settingsMenuPage = $instanceManager->getInstance(SettingsMenuPage::class);
                $message = sprintf(
                    $messagePlaceholder,
                    AdminHelpers::getSettingsPageTabURL($activateExtensionsModule),
                    sprintf(
                        '<code>%s > %s > %s</code>',
                        $settingsMenuPage->getMenuPageTitle(),
                        $settingsCategoryRegistry->getSettingsCategoryResolver($pluginManagementSettingsCategory)->getName($pluginManagementSettingsCategory),
                        $activateExtensionsModuleResolver->getName($activateExtensionsModule),
                    )
                );
            } catch (ModuleNotExistsException) {
                $message = match ($messagePlaceholderCode) {
                    'invalid' => __('The license is invalid. Please enter a new license key to enable it', 'gatographql'),
                    'unmatching' => __('The provided license key belongs to a different extension. Please enter the right license key to enable it', 'gatographql'),
                    default => __('Please enter the license key to enable it', 'gatographql')
                };
            }
            $adminNotice_safe = sprintf(
                __('<strong>%s</strong>: %s.', 'gatographql'),
                PluginStaticModuleConfiguration::displayGatoGraphQLPROBundleOnExtensionsPage() && !PluginStaticModuleConfiguration::displayGatoGraphQLPROFeatureBundlesOnExtensionsPage()
                    ? __('Gato GraphQL PRO', 'gatographql')
                    : $extensionName,
                $message
            );
            printf(
                '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                $adminNotice_safe
            );
        });
    }

    /**
     * @return array<string,ActiveLicenseCommercialExtensionData> Extension Slug => ActiveLicenseCommercialExtensionData
     */
    public function getNonActivatedLicenseCommercialExtensionSlugDataEntries(): array
    {
        return $this->nonActivatedLicenseCommercialExtensionSlugDataEntries;
    }

    /**
     * @return array<string,ActiveLicenseCommercialExtensionData> Extension Slug => ActiveLicenseCommercialExtensionData
     */
    public function getActivatedLicenseCommercialExtensionSlugDataEntries(): array
    {
        return $this->activatedLicenseCommercialExtensionSlugDataEntries;
    }

    /**
     * @return array<string,ActiveLicenseCommercialExtensionData> Extension Slug => ActiveLicenseCommercialExtensionData
     */
    public function getAllLicenseCommercialExtensionSlugDataEntries(): array
    {
        return array_merge(
            $this->getNonActivatedLicenseCommercialExtensionSlugDataEntries(),
            $this->getActivatedLicenseCommercialExtensionSlugDataEntries()
        );
    }

    /**
     * Call this method only after calling `assertCommercialLicenseHasBeenActivated`
     */
    public function isExtensionLicenseActive(string $extensionSlug): bool
    {
        return isset($this->activatedLicenseCommercialExtensionSlugDataEntries[$extensionSlug]);
    }

    /**
     * The main plugin goes first, when it has a license of its own, and
     * the extensions follow sorted by their product name, as the list
     * shows that name.
     *
     * @return array<string,string> Extension Slug => Extension Product Name
     */
    public function getCommercialExtensionSlugProductNames(): array
    {
        if ($this->commercialExtensionSlugProductNames === null) {
            $commercialExtensionSlugProductNames = array_map(
                fn (ActiveLicenseCommercialExtensionData $extensionData) => $extensionData->productName,
                $this->getAllLicenseCommercialExtensionSlugDataEntries(),
            );
            $mainPluginSlug = PluginApp::getMainPluginManager()->getPlugin()->getPluginSlug();
            uksort(
                $commercialExtensionSlugProductNames,
                function (string $slug, string $otherSlug) use ($commercialExtensionSlugProductNames, $mainPluginSlug): int {
                    if ($slug === $mainPluginSlug || $otherSlug === $mainPluginSlug) {
                        return ($otherSlug === $mainPluginSlug) <=> ($slug === $mainPluginSlug);
                    }
                    return strcasecmp($commercialExtensionSlugProductNames[$slug], $commercialExtensionSlugProductNames[$otherSlug])
                        ?: strcmp($slug, $otherSlug);
                }
            );
            $this->commercialExtensionSlugProductNames = $commercialExtensionSlugProductNames;
        }
        return $this->commercialExtensionSlugProductNames;
    }
}
