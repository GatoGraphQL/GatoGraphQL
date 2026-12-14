<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\PluginSkeleton;

use Exception;
use GatoGraphQL\ExternalDependencyWrappers\Symfony\Component\Exception\IOException;
use GatoGraphQL\ExternalDependencyWrappers\Symfony\Component\Filesystem\FilesystemWrapper;
use GatoGraphQL\GatoGraphQL\App;
use GatoGraphQL\GatoGraphQL\AppThread;
use GatoGraphQL\GatoGraphQL\Assets\EnqueuePluginAssetsTrait;
use GatoGraphQL\GatoGraphQL\ContainerLess\BeforeAppIsLoadedStaticHelpers;
use GatoGraphQL\GatoGraphQL\Container\InternalGraphQLServerContainerBuilderFactory;
use GatoGraphQL\GatoGraphQL\Container\InternalGraphQLServerSystemContainerBuilderFactory;
use GatoGraphQL\GatoGraphQL\Facades\Registries\CustomPostTypeRegistryFacade;
use GatoGraphQL\GatoGraphQL\Facades\Registries\TaxonomyRegistryFacade;
use GatoGraphQL\GatoGraphQL\Facades\Settings\InstalledDataSettingsManagerFacade;
use GatoGraphQL\GatoGraphQL\Facades\Settings\OptionNamespacerFacade;
use GatoGraphQL\GatoGraphQL\Facades\UserSettingsManagerFacade;
use GatoGraphQL\GatoGraphQL\Marketplace\Constants\LicenseProperties;
use GatoGraphQL\GatoGraphQL\Marketplace\Enums\LicenseStatus;
use GatoGraphQL\GatoGraphQL\Marketplace\LicenseValidationServiceInterface;
use GatoGraphQL\GatoGraphQL\Marketplace\DelegatingCommercialPluginUpdaterServiceInterface;
use GatoGraphQL\GatoGraphQL\PluginApp;
use GatoGraphQL\GatoGraphQL\PluginAppGraphQLServerNames;
use GatoGraphQL\GatoGraphQL\PluginAppHooks;
use GatoGraphQL\GatoGraphQL\Services\CustomPostTypes\CustomPostTypeInterface;
use GatoGraphQL\GatoGraphQL\Services\Taxonomies\TaxonomyInterface;
use GatoGraphQL\GatoGraphQL\Settings\Options;
use GatoGraphQL\GatoGraphQL\Settings\UserSettingsManagerInterface;
use GatoGraphQL\GatoGraphQL\StateManagers\AppThreadHookManagerWrapper;
use GatoGraphQL\GatoGraphQL\StaticHelpers\SettingsHelpers;
use GraphQLByPoP\GraphQLServer\AppStateProviderServices\GraphQLServerAppStateProviderServiceInterface;
use PoP\RootWP\AppLoader as WPDeferredAppLoader;
use PoP\RootWP\StateManagers\HookManager;
use PoP\Root\AppLoader as ImmediateAppLoader;
use PoP\Root\Environment as RootEnvironment;
use PoP\Root\Facades\Instances\InstanceManagerFacade;
use PoP\Root\Helpers\ClassHelpers;
use PoP\Root\Module\ModuleInterface;
use Throwable;
use WP_Theme;
use WP_Upgrader;

use function __;
use function add_action;
use function delete_option;
use function defined;
use function delete_transient;
use function do_action;
use function error_log;
use function function_exists;
use function get_called_class;
use function get_option;
use function get_transient;
use function is_admin;
use function json_encode;
use function ksort;
use function md5;
use function set_transient;
use function sprintf;
use function update_option;
use function wp_set_option_autoload;
use function in_array;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function time;
use function add_filter;

abstract class AbstractMainPlugin extends AbstractPlugin implements MainPluginInterface
{
    use EnqueuePluginAssetsTrait;

    /**
     * Seconds before a feature whose installing failed is tried again.
     */
    protected const FEATURE_INSTALLATION_RETRY_INTERVAL = 3600;

    /**
     * If there is any error when initializing the plugin,
     * set this var to `true` to stop loading it and show an error message.
     */
    private ?Exception $initializationException = null;

    protected MainPluginInitializationConfigurationInterface $pluginInitializationConfiguration;

    private ?UserSettingsManagerInterface $userSettingsManager = null;

    final protected function getUserSettingsManager(): UserSettingsManagerInterface
    {
        return $this->userSettingsManager ??= UserSettingsManagerFacade::getInstance();
    }

    public function __construct(
        string $pluginFile, /** The main plugin file */
        string $pluginVersion,
        ?string $pluginName = null,
        ?string $commitHash = null,
        ?string $pluginFolder = null,
        ?string $pluginURL = null,
        ?MainPluginInitializationConfigurationInterface $pluginInitializationConfiguration = null,
    ) {
        parent::__construct(
            $pluginFile,
            $pluginVersion,
            $pluginName,
            $commitHash,
            $pluginFolder,
            $pluginURL,
        );
        $this->pluginInitializationConfiguration = $pluginInitializationConfiguration ?? $this->createInitializationConfiguration();
    }

    protected function createInitializationConfiguration(): MainPluginInitializationConfigurationInterface
    {
        $pluginInitializationConfigurationClass = $this->getPluginInitializationConfigurationClass();
        return new $pluginInitializationConfigurationClass($this);
    }

    /**
     * PluginInitializationConfiguration class for the Plugin
     *
     * @return class-string<MainPluginInitializationConfigurationInterface>
     */
    protected function getPluginInitializationConfigurationClass(): string
    {
        $classNamespace = ClassHelpers::getClassPSR4Namespace(get_called_class());
        /** @var class-string<MainPluginInitializationConfigurationInterface> */
        return $classNamespace . '\\' . $this->getPluginInitializationConfigurationClassname();
    }

    protected function getPluginInitializationConfigurationClassname(): string
    {
        return 'PluginInitializationConfiguration';
    }

    /**
     * PluginInfo class name for the Plugin
     */
    protected function getPluginInfoClassName(): ?string
    {
        return 'PluginInfo';
    }

    /**
     * Configure the plugin.
     * This defines hooks to set environment variables,
     * so must be executed before those hooks are triggered for first time
     * (in ModuleConfiguration classes)
     */
    protected function callPluginInitializationConfiguration(): void
    {
        $this->pluginInitializationConfiguration->initialize();
    }

    /**
     * Add configuration for the Module classes
     *
     * @return array<class-string<ModuleInterface>,mixed> [key]: Module class, [value]: Configuration
     */
    public function getModuleClassConfiguration(): array
    {
        return $this->pluginInitializationConfiguration->getModuleClassConfiguration();
    }

    /**
     * Add schema Module classes to skip initializing
     *
     * @return array<class-string<ModuleInterface>> List of `Module` class which must not initialize their Schema services
     */
    public function getSchemaModuleClassesToSkip(): array
    {
        return $this->pluginInitializationConfiguration->getSchemaModuleClassesToSkip();
    }

    /**
     * This method dumps the container whenever activating a depended-upon
     * plugin, or deactivating a Gato GraphQL extension.
     *
     * When activating an extension plugin for Gato GraphQL,
     * the container will be regenerated through method
     * `handleNewActivations` (in this same class).
     *
     * When deactivating an extension, the cached service container
     * must be dumped, so that they can be regenerated.
     *
     * Likewise, when activating/deactivating a depended-upon plugin
     * (eg: "Events Manager", required by "Gato GraphQL - Events Manager")
     * the container must be regenerated.
     */
    public function maybeRegenerateContainerWhenPluginActivatedOrDeactivated(string $pluginFile): bool
    {
        if (in_array($pluginFile, $this->getDependentOnPluginFiles())) {
            $this->doRegenerateContainerWhenDependedUponPluginActivatedOrDeactivated([$pluginFile]);
            $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
            return true;
        }

        $extensionManager = PluginApp::getExtensionManager();
        if (in_array($pluginFile, $extensionManager->getInactiveExtensionsDependedUponPluginFiles())) {
            $this->doRegenerateContainerWhenDependedUponPluginActivatedOrDeactivated([$pluginFile]);
            $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
            return true;
        }

        /**
         * Check that the activated/deactivated plugin is
         * a Gato GraphQL extension, or any plugin depended-upon
         * by any extension.
         */
        $extensionBaseNameInstances = $extensionManager->getExtensions();
        foreach ($extensionBaseNameInstances as $extensionBaseName => $extensionInstance) {
            if (
                $extensionBaseName === $pluginFile
                || in_array($pluginFile, $extensionInstance->getDependentOnPluginFiles())
            ) {
                $this->doRegenerateContainerWhenDependedUponPluginActivatedOrDeactivated([$pluginFile]);
                $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
                return true;
            }
        }

        return false;
    }

    protected function doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated(): void
    {
        $this->purgeContainer();
    }

    /**
     * @param string[] $pluginFiles
     */
    protected function doRegenerateContainerWhenDependedUponPluginActivatedOrDeactivated(array $pluginFiles): void
    {
        $this->getUserSettingsManager()->storePluginOrThemeStatusChangeTransient($pluginFiles);
    }

    /**
     * This method dumps the container whenever activating/deactivating
     * a theme that Gato GraphQL or its extensions depend on.
     *
     * When activating/deactivating a theme that Gato GraphQL or any
     * extension depends on, the cached service container must be dumped,
     * so that it can be regenerated with the new theme's configuration.
     */
    public function maybeRegenerateContainerWhenThemeActivatedOrDeactivated(string $themeSlug): bool
    {
        if (in_array($themeSlug, $this->getDependentOnThemeSlugs())) {
            $this->doRegenerateContainerWhenDependedUponThemeActivatedOrDeactivated([$themeSlug]);
            $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
            return true;
        }

        $extensionManager = PluginApp::getExtensionManager();
        if (in_array($themeSlug, $extensionManager->getInactiveExtensionsDependedUponThemeSlugs())) {
            $this->doRegenerateContainerWhenDependedUponThemeActivatedOrDeactivated([$themeSlug]);
            $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
            return true;
        }

        /**
         * Check that the activated/deactivated theme is
         * depended upon by any extension.
         */
        $extensionBaseNameInstances = $extensionManager->getExtensions();
        foreach ($extensionBaseNameInstances as $extensionInstance) {
            if (in_array($themeSlug, $extensionInstance->getDependentOnThemeSlugs())) {
                $this->doRegenerateContainerWhenDependedUponThemeActivatedOrDeactivated([$themeSlug]);
                $this->doRegenerateContainerWhenDependedUponPluginOrThemeActivatedOrDeactivated();
                return true;
            }
        }

        return false;
    }

    /**
     * @param string[] $themeSlugs
     */
    protected function doRegenerateContainerWhenDependedUponThemeActivatedOrDeactivated(array $themeSlugs): void
    {
        $this->getUserSettingsManager()->storePluginOrThemeStatusChangeTransient($themeSlugs);
    }

    /**
     * When updating a plugin or theme from the wp-admin Updates screen,
     * purge the container to avoid the plugin being inactive,
     * yet the compiled container still loads its code.
     *
     * @param array<string,mixed> $options
     *
     * @see https://developer.wordpress.org/reference/hooks/upgrader_process_complete/
     */
    public function maybeRegenerateContainerWhenPluginOrThemeUpdated(
        WP_Upgrader $upgrader_object,
        array $options,
    ): void {
        if ($options['action'] !== 'update') {
            return;
        }

        // Handle plugin updates
        if ($options['type'] === 'plugin') {
            /** @var string $pluginFile */
            foreach ($options['plugins'] as $pluginFile) {
                $purgedContainer = $this->maybeRegenerateContainerWhenPluginActivatedOrDeactivated($pluginFile);
                if ($purgedContainer) {
                    return;
                }
            }
            return;
        }

        // Handle theme updates
        if ($options['type'] === 'theme') {
            /** @var string $themeSlug */
            foreach ($options['themes'] as $themeSlug) {
                $purgedContainer = $this->maybeRegenerateContainerWhenThemeActivatedOrDeactivated($themeSlug);
                if ($purgedContainer) {
                    return;
                }
            }
        }
    }

    /**
     * Override for each specific Plugin.
     *
     * @param string[] $actions
     * @return string[]
     */
    public function getPluginActionLinks(array $actions): array
    {
        return $actions;
    }

    /**
     * When deactivating the main plugin or an extension,
     * remove the stored version from the DB
     */
    public function maybeRemoveStoredPluginVersionWhenPluginDeactivated(string $pluginFile): void
    {
        $removePluginFileFromStoredPluginVersions = false;

        // Check if this is the main plugin
        if (PluginApp::getMainPlugin()->getPluginFile() === $pluginFile) {
            $removePluginFileFromStoredPluginVersions = true;
        } else {
            // Check if this is any extension plugin
            $extensionManager = PluginApp::getExtensionManager();
            $extensionBaseNames = array_keys($extensionManager->getExtensions());
            $removePluginFileFromStoredPluginVersions = in_array($pluginFile, $extensionBaseNames);
        }

        if (!$removePluginFileFromStoredPluginVersions) {
            return;
        }

        $this->removePluginFileFromStoredPluginVersions($pluginFile);
    }

    protected function removePluginFileFromStoredPluginVersions(string $pluginBaseName): void
    {
        $optionNamespacer = OptionNamespacerFacade::getInstance();
        $option = $optionNamespacer->namespaceOption(PluginOptions::PLUGIN_VERSIONS);
        $storedPluginVersions = get_option($option, []);
        unset($storedPluginVersions[$pluginBaseName]);
        update_option($option, $storedPluginVersions, false);

        /**
         * Have the next request compare the versions in full, so that
         * activating the plugin again is noticed whatever the hash says.
         */
        delete_option($optionNamespacer->namespaceOption(PluginOptions::PLUGIN_VERSIONS_FINGERPRINT));
    }

    /**
     * Remove the cached folders (service container and config),
     * and regenerate the timestamp
     */
    protected function purgeContainer(): void
    {
        $this->removeCachedFolders();

        // Regenerate the timestamp
        $this->getUserSettingsManager()->storeContainerTimestamp();

        // Store empty settings
        $this->maybeStoreEmptySettings();
    }

    /**
     * If accessing the plugin for first time, save empty settings
     * for ALL the options, so that hook "update_option_{$option}"
     * is triggered the first time the user saves the settings
     * (otherwise the entry is created, and the hook is not fired).
     */
    protected function maybeStoreEmptySettings(): void
    {
        foreach ($this->getAllSettingsOptions() as $option) {
            if (get_option($option) !== false) {
                continue;
            }
            update_option($option, []);
        }
    }

    /**
     * @return string[]
     */
    protected function getAllSettingsOptions(): array
    {
        $optionNamespacer = OptionNamespacerFacade::getInstance();
        return array_map(
            $optionNamespacer->namespaceOption(...),
            [
                Options::ENDPOINT_CONFIGURATION,
                Options::SCHEMA_CONFIGURATION,
                Options::SCHEMA_TYPE_CONFIGURATION,
                Options::SERVER_CONFIGURATION,
                Options::PLUGIN_CONFIGURATION,
                Options::API_KEYS,
                Options::PLUGIN_MANAGEMENT,
            ]
        );
    }

    /**
     * Remove the cached folders
     */
    protected function removeCachedFolders(): void
    {
        $fileSystemWrapper = new FilesystemWrapper();
        try {
            /** @var MainPluginInfoInterface */
            $mainPluginInfo = PluginApp::getMainPlugin()->getInfo();
            $fileSystemWrapper->remove($mainPluginInfo->getCacheDir());
        } catch (IOException) {
            // If the folder does not exist, do nothing
        }
    }

    /**
     * Remove permalinks when deactivating the plugin
     *
     * @see https://developer.wordpress.org/plugins/plugin-basics/activation-deactivation-hooks/
     */
    public function deactivate(): void
    {
        parent::deactivate();

        // Remove the timestamps
        $this->removeTimestamps();
    }

    /**
     * Regenerate the timestamps
     */
    protected function removeTimestamps(): void
    {
        $this->getUserSettingsManager()->removeTimestamps();
    }

    /**
     * There are three stages for the main plugin, and for each extension plugin:
     * `setup`, `initialize` and `boot`.
     *
     * This is because:
     *
     * - The plugin must execute its logic before the extensions
     * - The services can't be booted before all services have been initialized
     *
     * To attain the needed order, we execute them using hook "plugins_loaded",
     * with all the priorities defined in PluginLifecyclePriorities
     */
    public function setup(): void
    {
        parent::setup();

        /**
         * Logic to execute before the App is loaded
         */
        BeforeAppIsLoadedStaticHelpers::executeBeforeAppIsLoadedMethods();

        /**
         * Operations to do when activating/deactivating plugins
         */
        add_action(
            'activate_plugin',
            function (string $pluginFile): void {
                $this->maybeRegenerateContainerWhenPluginActivatedOrDeactivated($pluginFile);
            }
        );
        add_action(
            'deactivate_plugin',
            function (string $pluginFile): void {
                $this->maybeRegenerateContainerWhenPluginActivatedOrDeactivated($pluginFile);
            }
        );
        add_action('deactivate_plugin', $this->maybeRemoveStoredPluginVersionWhenPluginDeactivated(...));

        /**
         * Operations to do when activating/deactivating themes
         */
        add_action(
            'switch_theme',
            function (string $newThemeName, WP_Theme $newTheme, WP_Theme $oldTheme): void {
                $purgedContainer = $this->maybeRegenerateContainerWhenThemeActivatedOrDeactivated($newTheme->get_stylesheet());
                if ($purgedContainer) {
                    return;
                }
                if ($newTheme->get_stylesheet() !== $newTheme->get_template()) {
                    $purgedContainer = $this->maybeRegenerateContainerWhenThemeActivatedOrDeactivated($newTheme->get_template());
                    if ($purgedContainer) {
                        return;
                    }
                }
                $purgedContainer = $this->maybeRegenerateContainerWhenThemeActivatedOrDeactivated($oldTheme->get_stylesheet());
                if ($purgedContainer) {
                    return;
                }
                if ($oldTheme->get_stylesheet() !== $oldTheme->get_template()) {
                    $purgedContainer = $this->maybeRegenerateContainerWhenThemeActivatedOrDeactivated($oldTheme->get_template());
                }
            },
            10,
            3
        );

        add_action('upgrader_process_complete', $this->maybeRegenerateContainerWhenPluginOrThemeUpdated(...), 10, 2);

        add_filter('plugin_action_links_' . PluginApp::getMainPlugin()->getPluginBaseName(), $this->getPluginActionLinks(...), 10, 1);

        // Load CSS assets
        add_action('admin_enqueue_scripts', function (): void {
            $this->enqueueMainPluginAssetStyle(
                'gatographql-styles',
                'assets/css/styles.css'
            );
        });

        // Dump the container whenever a new plugin or extension is activated
        $this->handleNewActivations();

        // Create whatever the plugin and its extensions need on the site
        $this->handleFeatureInstallation();

        // Initialize the procedure to register/initialize plugin and extensions
        $this->executeSetupProcedure();

        // Maybe revalidate the commercial licenses
        $this->handleCommercialExtensions();
    }

    /**
     * Install the features the plugin and its extensions declare, and record
     * what has been installed so that uninstalling can undo it.
     *
     * This runs on every request, and not only when the plugin has just been
     * activated or updated, because a feature is infrastructure: a table
     * dropped by hand, or a database restored from a backup taken before it
     * existed, must be recovered without the user being told to reactivate
     * the plugin. Checking costs a single option read.
     */
    protected function handleFeatureInstallation(): void
    {
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (string $pluginAppGraphQLServerName): void {
                if (
                    $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                    || $this->initializationException !== null
                ) {
                    return;
                }
                /**
                 * Collecting the installers resolves services, and a
                 * container cached under a different context than the one
                 * running (a license just activated, say) does not hold
                 * them: that is logged, and left to the next request, as
                 * this runs on every one and must not take the site down.
                 */
                try {
                    $this->maybeInstallFeatures();
                } catch (Throwable $throwable) {
                    error_log(sprintf(
                        '[%s] Installing features failed: %s',
                        $this->getPluginName(),
                        $throwable->getMessage()
                    ));
                }
                $this->storeUninstallIdentity();
            },
            PluginLifecyclePriorities::AFTER_EVERYTHING
        );
    }

    /**
     * Install every feature whose data is not already at the version the
     * code expects.
     *
     * The versions are compared for equality, and not for the installed one
     * being behind: a site which rolls the plugin back then has data ahead
     * of its code, and must have the older installer run over it, so that
     * the data is brought back to the shape that code expects. Comparing
     * with `>=` would skip it, and leave the older code reading data it
     * does not know. Rolling back is safe because `dbDelta()` never drops a
     * column, so a column only the newer version knew about survives unused
     * alongside the rows.
     */
    protected function maybeInstallFeatures(): void
    {
        $installedDataSettingsManager = InstalledDataSettingsManagerFacade::getInstance();
        $featureInstallersToInstall = [];
        foreach ($this->getAllFeatureInstallers() as $featureInstaller) {
            if ($installedDataSettingsManager->getInstalledFeatureVersion($featureInstaller->getFeatureSlug()) === $featureInstaller->getFeatureVersion()) {
                continue;
            }
            if ($this->isFeatureInstallationOnHold($featureInstaller)) {
                continue;
            }
            $featureInstallersToInstall[] = $featureInstaller;
        }
        if ($featureInstallersToInstall === []) {
            return;
        }

        /**
         * Two requests arriving together, the first ones after an update,
         * would both find the version behind and both run the installer.
         * The one which does not get the lock leaves it to the other: it
         * will find the version recorded on its next request, or the lock
         * released if the other failed.
         */
        $transientName = OptionNamespacerFacade::getInstance()->namespaceOption('installing-features');
        if (get_transient($transientName) !== false) {
            return;
        }
        set_transient($transientName, true, 30);
        try {
            foreach ($featureInstallersToInstall as $featureInstaller) {
                $this->installFeature($featureInstaller);
            }
        } finally {
            delete_transient($transientName);
        }
    }

    /**
     * The version is recorded only once installing has returned, so that a
     * failure is retried instead of being remembered as done. The failure
     * itself is logged and swallowed: this runs on every request, and a
     * feature which cannot be installed must not take the site down with
     * it. Nor must it be attempted on every request: a database user
     * without the rights to create a table would fail the same way each
     * time, so the attempt is put off for a while.
     *
     * Public so that a feature which finds its data gone by hand (a table
     * dropped, say) can have it installed again through the same logging,
     * recording and putting off, rather than through a path of its own.
     */
    public function installFeature(FeatureInstallerInterface $featureInstaller): void
    {
        $installedDataSettingsManager = InstalledDataSettingsManagerFacade::getInstance();
        try {
            $featureInstaller->install();
        } catch (Throwable $throwable) {
            error_log(sprintf(
                '[%s] Installing feature "%s" (version %s) failed, and will be tried again in an hour: %s',
                $this->getPluginName(),
                $featureInstaller->getFeatureSlug(),
                $featureInstaller->getFeatureVersion(),
                $throwable->getMessage()
            ));
            set_transient(
                $this->getFeatureInstallationFailedTransientName($featureInstaller),
                true,
                self::FEATURE_INSTALLATION_RETRY_INTERVAL
            );
            return;
        }
        $installedDataSettingsManager->storeInstalledFeatureVersion(
            $featureInstaller->getFeatureSlug(),
            $featureInstaller->getFeatureVersion(),
            $featureInstaller->getTableNames()
        );
    }

    public function isFeatureInstallationOnHold(FeatureInstallerInterface $featureInstaller): bool
    {
        return get_transient($this->getFeatureInstallationFailedTransientName($featureInstaller)) !== false;
    }

    /**
     * The version is part of the name, so that an update shipping a fixed
     * installer within the hour is not held back by the failure of the
     * one it replaces.
     */
    protected function getFeatureInstallationFailedTransientName(FeatureInstallerInterface $featureInstaller): string
    {
        return OptionNamespacerFacade::getInstance()->namespaceOption(sprintf(
            'installing-feature-failed-%s-%s',
            $featureInstaller->getFeatureSlug(),
            $featureInstaller->getFeatureVersion()
        ));
    }

    /**
     * The feature slugs must be unique across the plugin and its extensions,
     * as they share a single record: two installers under one slug would
     * each find the other's version recorded and take turns installing, on
     * every request. The second one is dropped and the clash logged.
     *
     * @return FeatureInstallerInterface[]
     */
    protected function getAllFeatureInstallers(): array
    {
        $featureInstallers = $this->getFeatureInstallers();
        foreach (PluginApp::getExtensionManager()->getExtensions() as $extension) {
            $featureInstallers = array_merge(
                $featureInstallers,
                $extension->getFeatureInstallers()
            );
        }
        $featureInstallersBySlug = [];
        foreach ($featureInstallers as $featureInstaller) {
            $featureSlug = $featureInstaller->getFeatureSlug();
            if (isset($featureInstallersBySlug[$featureSlug])) {
                error_log(sprintf(
                    '[%s] Feature slug "%s" is declared by more than one installer (%s and %s); only the first one is installed',
                    $this->getPluginName(),
                    $featureSlug,
                    $featureInstallersBySlug[$featureSlug]::class,
                    $featureInstaller::class
                ));
                continue;
            }
            $featureInstallersBySlug[$featureSlug] = $featureInstaller;
        }
        return array_values($featureInstallersBySlug);
    }

    /**
     * `uninstall.php` runs with WordPress loaded but the plugin not
     * bootstrapped, so everything it needs to recognise this plugin's data
     * is recorded here, while the plugin still can.
     */
    protected function storeUninstallIdentity(): void
    {
        $customPostTypeRegistry = CustomPostTypeRegistryFacade::getInstance();
        $customPostTypes = array_map(
            static fn (CustomPostTypeInterface $customPostType): string => $customPostType->getCustomPostType(),
            array_values($customPostTypeRegistry->getCustomPostTypes())
        );

        $taxonomyRegistry = TaxonomyRegistryFacade::getInstance();
        $taxonomies = array_map(
            static fn (TaxonomyInterface $taxonomy): string => $taxonomy->getTaxonomy(),
            array_values($taxonomyRegistry->getTaxonomies())
        );

        InstalledDataSettingsManagerFacade::getInstance()->storeUninstallIdentity($customPostTypes, $taxonomies);
    }

    /**
     * Check if the plugin has just been activated or updated,
     * or if an extension has just been activated.
     *
     * Regenerate the container here, and not in the `activate` function,
     * because `activate` doesn't get called within the "plugins_loaded" hook.
     * This is not an issue to register the main plugin, but it is for extensions,
     * since they need to ask if the main plugin exists (since AbstractExtension
     * is located there), and that can only be done in "plugins_loaded".
     *
     * The check runs on every request, and not only in wp-admin. A site may
     * be updated through WP-CLI (`wp plugin update`, or `wp plugin install
     * --force`), or by WordPress itself in the background, from WP-Cron, and
     * nobody might open wp-admin for a long while afterwards. Until the update
     * is noticed, the plugin does not install the setup data of the new
     * version, so the site keeps running with the previous version's data
     * (eg: the persisted queries that an extension ships and updates).
     *
     * Checking costs no query while nothing has changed: the plugin compares
     * a hash of the versions with an autoloaded option, and reads the stored
     * versions only when the two differ.
     */
    protected function handleNewActivations(): void
    {
        /**
         * Logic to check if the main plugin or any extension has
         * just been activated or updated.
         */
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (string $pluginAppGraphQLServerName): void {
                if (
                    $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                    || $this->initializationException !== null
                ) {
                    return;
                }

                $registeredExtensionBaseNameInstances = PluginApp::getExtensionManager()->getExtensions();

                /**
                 * The flags below are set by actions taken in wp-admin or
                 * through WP-CLI (activating a license, or a plugin or theme
                 * the plugin depends on). Reading them costs a query each, so
                 * the plugin does not read them on the front end.
                 */
                $checkStatusChangeFlags = is_admin() || $this->isWPCLI();

                /**
                 * Check if there's a flag to flush the rewrite rules.
                 *
                 * Calling `flush_rewrite_rules` when activating the extension's
                 * license (in options.php) doesn't work, the CPTs do not load
                 * properly afterwards. This must be invoked right after. That's
                 * why we use a timestamp as a flag to indicate this state.
                 *
                 * @see layers/GatoGraphQLForWP/plugins/gatographql/src/Marketplace/LicenseValidationService.php `activateDeactivateValidateGatoGraphQLCommercialExtensions`
                 */
                $userSettingsManager = $this->getUserSettingsManager();
                $justActivatedLicenseExtensionNames = $checkStatusChangeFlags ? $userSettingsManager->getJustActivatedLicenseTransientExtensionNames() : null;
                if ($justActivatedLicenseExtensionNames !== null && $justActivatedLicenseExtensionNames !== []) {
                    $userSettingsManager->removeJustActivatedLicenseTransient();
                    $this->enqueueFlushRewriteRules();

                    /**
                     * Allow to install plugin setup data after
                     * a commercial license has been activated
                     */
                    add_action(
                        PluginAppHooks::INITIALIZE_APP,
                        function (string $pluginAppGraphQLServerName) use ($registeredExtensionBaseNameInstances, $justActivatedLicenseExtensionNames): void {
                            if (
                                $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                                || $this->initializationException !== null
                            ) {
                                return;
                            }

                            if (in_array($this->pluginSlug, $justActivatedLicenseExtensionNames)) {
                                $this->isLicenseJustActivated();
                            }
                            foreach ($registeredExtensionBaseNameInstances as $extensionInstance) {
                                if (!in_array($extensionInstance->getPluginSlug(), $justActivatedLicenseExtensionNames)) {
                                    continue;
                                }
                                $extensionInstance->isLicenseJustActivated();
                            }
                        },
                        PluginLifecyclePriorities::AFTER_EVERYTHING
                    );
                }

                $pluginFilesOrThemeSlugsWithStatusChange = $checkStatusChangeFlags ? $userSettingsManager->getPluginOrThemeStatusChangeTransient() : null;
                if ($pluginFilesOrThemeSlugsWithStatusChange !== null && $pluginFilesOrThemeSlugsWithStatusChange !== []) {
                    $userSettingsManager->removePluginOrThemeStatusChangeTransient();

                    /**
                     * Allow to execute actions after a depended-upon plugin or theme's status has changed
                     */
                    add_action(
                        PluginAppHooks::INITIALIZE_APP,
                        function (string $pluginAppGraphQLServerName) use ($registeredExtensionBaseNameInstances, $pluginFilesOrThemeSlugsWithStatusChange): void {
                            if (
                                $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                                || $this->initializationException !== null
                            ) {
                                return;
                            }

                            $this->dependedUponPluginOrThemeStatusJustChanged($pluginFilesOrThemeSlugsWithStatusChange);
                            foreach ($registeredExtensionBaseNameInstances as $extensionInstance) {
                                $extensionInstance->dependedUponPluginOrThemeStatusJustChanged($pluginFilesOrThemeSlugsWithStatusChange);
                            }
                        },
                        PluginLifecyclePriorities::AFTER_EVERYTHING
                    );
                }

                $optionNamespacer = OptionNamespacerFacade::getInstance();
                $fingerprintOption = $optionNamespacer->namespaceOption(PluginOptions::PLUGIN_VERSIONS_FINGERPRINT);
                $pluginVersionsFingerprint = $this->getPluginVersionsFingerprint($registeredExtensionBaseNameInstances);
                if (get_option($fingerprintOption) === $pluginVersionsFingerprint) {
                    return;
                }

                $option = $optionNamespacer->namespaceOption(PluginOptions::PLUGIN_VERSIONS);
                $storedPluginVersions = get_option($option, []);

                // Check if the main plugin has been activated or updated
                $isMainPluginJustActivated = !isset($storedPluginVersions[$this->pluginBaseName]);
                $isMainPluginJustUpdated = !$isMainPluginJustActivated && $storedPluginVersions[$this->pluginBaseName] !== $this->getPluginVersionWithCommitHash();

                // Check if any extension has been activated or updated
                $justActivatedExtensions = [];
                $justUpdatedExtensions = [];
                foreach ($registeredExtensionBaseNameInstances as $extensionBaseName => $extensionInstance) {
                    if (!isset($storedPluginVersions[$extensionBaseName])) {
                        $justActivatedExtensions[$extensionBaseName] = $extensionInstance;
                    } elseif ($storedPluginVersions[$extensionBaseName] !== $extensionInstance->getPluginVersionWithCommitHash()) {
                        $justUpdatedExtensions[$extensionBaseName] = $extensionInstance;
                    }
                }

                // If there were no changes, nothing to do
                if (
                    !$isMainPluginJustActivated
                    && !$isMainPluginJustUpdated
                    && $justActivatedExtensions === []
                    && $justUpdatedExtensions === []
                ) {
                    update_option($fingerprintOption, $pluginVersionsFingerprint, true);
                    return;
                }

                /**
                 * Out of wp-admin, many requests may arrive together right
                 * after an update, and all of them would find the versions
                 * behind. Only one of them must purge the container and
                 * install the setup data: the others leave it to that one.
                 * If it fails, the lock expires and a later request tries
                 * again, as the versions were not recorded.
                 */
                $lockTransientName = $optionNamespacer->namespaceOption('handling-new-activations');
                if (get_transient($lockTransientName) !== false) {
                    return;
                }
                set_transient($lockTransientName, true, 60);

                $previousPluginVersions = $storedPluginVersions;

                // Recalculate the updated entry and update on the DB
                $storedPluginVersions[$this->pluginBaseName] = $this->getPluginVersionWithCommitHash();
                foreach (array_merge($justActivatedExtensions, $justUpdatedExtensions) as $extensionBaseName => $extensionInstance) {
                    $storedPluginVersions[$extensionBaseName] = $extensionInstance->getPluginVersionWithCommitHash();
                }

                // Regenerate the timestamp, to generate the service container
                $this->purgeContainer();

                /**
                 * Enable to implement custom additional functionality (eg: show admin notice with changelog)
                 * Watch out! Execute at the very end, just in case they need to access the service container,
                 * which is not initialized yet (eg: for calling `$userSettingsManager->getSetting`)
                 */
                add_action(
                    PluginAppHooks::INITIALIZE_APP,
                    function (string $pluginAppGraphQLServerName) use (
                        $isMainPluginJustActivated,
                        $isMainPluginJustUpdated,
                        $previousPluginVersions,
                        $storedPluginVersions,
                        $justActivatedExtensions,
                        $justUpdatedExtensions,
                        $option,
                        $fingerprintOption,
                        $pluginVersionsFingerprint,
                        $lockTransientName,
                    ): void {
                        if (
                            $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                            || $this->initializationException !== null
                        ) {
                            return;
                        }
                        /**
                         * Update the versions only now, as to be sure that
                         * compiling the container has ended successfully.
                         *
                         * Otherwise, if it produces a fatal error (because the
                         * script takes too long to execute), we don't want
                         * to reference the cached container (which may contain
                         * garbage)
                         *
                         * @see https://github.com/GatoGraphQL/GatoGraphQL/issues/2631
                         */
                        update_option($option, $storedPluginVersions, false);
                        update_option($fingerprintOption, $pluginVersionsFingerprint, true);
                        delete_transient($lockTransientName);

                        if ($isMainPluginJustActivated) {
                            $this->pluginJustActivated();
                        } elseif ($isMainPluginJustUpdated) {
                            $this->pluginJustUpdated($storedPluginVersions[$this->pluginBaseName], $previousPluginVersions[$this->pluginBaseName]);
                        }
                        foreach ($justActivatedExtensions as $extensionBaseName => $extensionInstance) {
                            $extensionInstance->pluginJustActivated();
                        }
                        foreach ($justUpdatedExtensions as $extensionBaseName => $extensionInstance) {
                            $extensionInstance->pluginJustUpdated($storedPluginVersions[$extensionBaseName], $previousPluginVersions[$extensionBaseName]);
                        }
                    },
                    PluginLifecyclePriorities::AFTER_EVERYTHING
                );

                $this->enqueueFlushRewriteRules();
            },
            PluginLifecyclePriorities::HANDLE_NEW_ACTIVATIONS
        );
    }

    /**
     * A hash of the versions of the plugin and of the extensions loaded
     * on this request, to compare with the one stored the last time.
     *
     * @param array<string,ExtensionInterface> $registeredExtensionBaseNameInstances
     */
    protected function getPluginVersionsFingerprint(array $registeredExtensionBaseNameInstances): string
    {
        $pluginVersions = [
            $this->pluginBaseName => $this->getPluginVersionWithCommitHash(),
        ];
        foreach ($registeredExtensionBaseNameInstances as $extensionBaseName => $extensionInstance) {
            $pluginVersions[$extensionBaseName] = $extensionInstance->getPluginVersionWithCommitHash();
        }
        ksort($pluginVersions);
        return md5((string) json_encode($pluginVersions));
    }

    protected function isWPCLI(): bool
    {
        return defined('WP_CLI') && WP_CLI;
    }

    protected function enqueueFlushRewriteRules(): void
    {
        /**
         * Execute at the end of hook "init", because
         * `AbstractCustomPostType` initializes the
         * custom post types on this hook, and the CPT
         * also adds rewrites that must be flushed.
         *
         * Watch out! Can't do `flush_rewrite_rules(...)`,
         * because then Rector throws Exception:
         *
         *   Call to undefined method PhpParser\PrettyPrinter\Standard::pPHPStan_Node_FunctionCallableNode()". On line: 499
         */
        add_action('init', 'flush_rewrite_rules', PHP_INT_MAX);
    }

    /**
     * After an X number of days, revalidate if the commercial
     * licenses are still active.
     *
     * For this, store the latest "license check" timestamp in
     * the DB, and check if that amount of time has been through,
     * if so perform the check
     */
    protected function handleCommercialExtensions(): void
    {
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (string $pluginAppGraphQLServerName): void {
                if (
                    $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                    || !is_admin()
                    || $this->initializationException !== null
                ) {
                    return;
                }

                /**
                 * Only validate while some License is active.
                 *
                 * Execute this logic only now, inside the hook, to make
                 * sure that `$extensionManager->assertCommercialLicenseHasBeenActivated(...)`
                 * has been invoked
                 */
                $extensionManager = PluginApp::getExtensionManager();
                if ($extensionManager->getActivatedLicenseCommercialExtensionSlugDataEntries() === []) {
                    return;
                }

                $this->maybeRevalidateActiveCommercialLicenses();
                $this->useMarketplacePluginUpdaterForActiveCommercialExtensions();
            },
            PluginLifecyclePriorities::HANDLE_COMMERCIAL_EXTENSIONS
        );
    }

    /**
     * After an X number of days, revalidate if the commercial
     * licenses are still active.
     *
     * For this, store the latest "license check" timestamp in
     * the DB, and check if that amount of time has been through,
     * if so perform the check
     */
    protected function maybeRevalidateActiveCommercialLicenses(): void
    {
        $numberOfDaysToRevalidateCommercialExtensionActivatedLicenses = $this->getNumberOfDaysToRevalidateCommercialExtensionActivatedLicenses();
        if ($numberOfDaysToRevalidateCommercialExtensionActivatedLicenses === null) {
            return;
        }

        // Check if the X number of days have already passed
        $numberOfSecondsToRevalidateCommercialExtensionActivatedLicenses = $numberOfDaysToRevalidateCommercialExtensionActivatedLicenses * 86400;
        $now = time();
        $licenseCheckTimestamp = $this->getUserSettingsManager()->getLicenseCheckTimestamp() ?? 0; // If `null`, execute the license check
        if (($now - $licenseCheckTimestamp) < $numberOfSecondsToRevalidateCommercialExtensionActivatedLicenses) {
            return;
        }

        $this->revalidateCommercialExtensionActivatedLicenses();
    }

    /**
     * Use the Marketplace provider's service to
     * update the active commercial extensions
     */
    protected function useMarketplacePluginUpdaterForActiveCommercialExtensions(): void
    {
        $commercialExtensionActivatedLicenseKeys = $this->getCommercialExtensionActivatedLicenseKeys();
        if ($commercialExtensionActivatedLicenseKeys === []) {
            return;
        }

        // Only for the actual plugin in PROD, not in DEV
        if (RootEnvironment::isApplicationEnvironmentDev()) {
            return;
        }

        $instanceManager = InstanceManagerFacade::getInstance();
        /** @var DelegatingCommercialPluginUpdaterServiceInterface */
        $delegatingCommercialPluginUpdaterService = $instanceManager->getInstance(DelegatingCommercialPluginUpdaterServiceInterface::class);

        $delegatingCommercialPluginUpdaterService->setupMarketplacePluginUpdaterForExtensions(
            $commercialExtensionActivatedLicenseKeys
        );
    }

    /**
     * Execute logic after the plugin/extension has just been updated
     */
    public function pluginJustUpdated(string $newVersion, string $previousVersion): void
    {
        parent::pluginJustUpdated($newVersion, $previousVersion);

        $this->stopAutoloadingTheOptionsThatNeedNotBe();
        $this->revalidateCommercialExtensionActivatedLicenses();
    }

    /**
     * Execute logic after the plugin has just been activated
     *
     * The migration below runs here as well as on an update, because the
     * common way of updating never reaches the update path.
     *
     * Deactivating removes the plugin's entry from the stored versions, so
     * the deactivate/replace/activate sequence — which is how a plugin
     * uploaded as a zip is installed — comes back with nothing to compare
     * against and is read as a first activation rather than as an update.
     * The autoload flags were then never migrated on exactly the sites that
     * had the most to gain from it, and no later run would try again:
     * `update_option()` returns at its "the value is the same" check before
     * it looks at the flag, so an option whose value has settled keeps
     * whatever it was first written with, indefinitely.
     *
     * It is cheap and it is idempotent, so running it on both paths costs a
     * site nothing and is the difference between a fix that lands and one
     * that only lands sometimes.
     */
    public function pluginJustActivated(): void
    {
        parent::pluginJustActivated();

        $this->stopAutoloadingTheOptionsThatNeedNotBe();
    }

    /**
     * The options this plugin writes with `$autoload` set to `false` are
     * only written that way when their value changes, and that is not the
     * same as their being migrated.
     *
     * `update_option()` returns at its "the value is the same" check before
     * it ever looks at the autoload argument, so passing `false` never flips
     * a row already stored as autoloaded unless the value happens to change
     * at the same moment. The one that matters most is the AI model
     * catalogue: it is refetched every few days, and when the provider's
     * list has not changed the array written back is identical — so the
     * hundreds of kilobytes stayed autoloaded on every page load of the site,
     * indefinitely, while the release note said they would stop.
     *
     * `wp_set_option_autoload()` sets the flag whatever the value is. It
     * arrived in WordPress 6.4 and this plugin supports older, so a site
     * without it keeps the previous behaviour rather than failing.
     */
    protected function stopAutoloadingTheOptionsThatNeedNotBe(): void
    {
        if (!function_exists('wp_set_option_autoload')) {
            return;
        }

        $optionNamespacer = OptionNamespacerFacade::getInstance();
        $options = [
            Options::JSON_DATA,
            Options::LOG_COUNTS,
            Options::TRANSIENTS,
            PluginOptions::PLUGIN_VERSIONS,
        ];
        foreach ($options as $option) {
            wp_set_option_autoload($optionNamespacer->namespaceOption($option), false);
        }
    }

    /**
     * Provide the number of days after which to revalidate if the
     * commercial licenses are still active, or `null` to disable
     * the check.
     */
    protected function getNumberOfDaysToRevalidateCommercialExtensionActivatedLicenses(): ?int
    {
        return RootEnvironment::isApplicationEnvironmentDev() ? 7 : 3;
    }

    /**
     * Execute a /validate operation for all existing
     * licenses on the site. If any license has been
     * disabled, the corresponding extension will also
     * be disabled.
     */
    protected function revalidateCommercialExtensionActivatedLicenses(): void
    {
        $commercialExtensionActivatedLicenseKeys = $this->getCommercialExtensionActivatedLicenseKeys();
        if ($commercialExtensionActivatedLicenseKeys === []) {
            return;
        }

        $instanceManager = InstanceManagerFacade::getInstance();
        /** @var LicenseValidationServiceInterface */
        $licenseValidationService = $instanceManager->getInstance(LicenseValidationServiceInterface::class);

        $licenseValidationService->validateGatoGraphQLCommercialExtensions(
            $commercialExtensionActivatedLicenseKeys
        );
    }

    /**
     * @return array<string,string> Key: extension slug, Value: License key
     */
    protected function getCommercialExtensionActivatedLicenseKeys(): array
    {
        $commercialExtensionActivatedLicenseKeys = [];

        $optionNamespacer = OptionNamespacerFacade::getInstance();

        /** @var array<string,mixed> */
        $commercialExtensionActivatedLicenseEntries = get_option($optionNamespacer->namespaceOption(Options::COMMERCIAL_EXTENSION_ACTIVATED_LICENSE_ENTRIES), []);
        foreach ($commercialExtensionActivatedLicenseEntries as $extensionSlug => $extensionLicenseProperties) {
            $commercialExtensionActivatedLicenseKeys[$extensionSlug] = $extensionLicenseProperties[LicenseProperties::LICENSE_KEY];
        }

        return $commercialExtensionActivatedLicenseKeys;
    }

    /**
     * There are three stages for the main plugin, and for each extension plugin:
     * `setup`, `initialize` and `boot`.
     *
     * This is because:
     *
     * - The plugin must execute its logic before the extensions
     * - The services can't be booted before all services have been initialized
     *
     * To attain the needed order, we execute them using hook "plugins_loaded",
     * with all the priorities defined in PluginLifecyclePriorities
     */
    final protected function executeSetupProcedure(): void
    {
        /**
         * Wait until "plugins_loaded" to initialize the plugin, because:
         *
         * - ModuleListTableAction requires `wp_verify_nonce`, loaded in pluggable.php
         * - Allow other plugins to inject their own functionality
         */
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            /**
             * @var array<string,mixed> $pluginAppGraphQLServerContext
             */
            function (string $pluginAppGraphQLServerName, array $pluginAppGraphQLServerContext): void {
                /**
                 * The "external" (i.e. standard) server has not been initialized yet,
                 * hence there can be no Initialization Exception
                 */
                if (
                    $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL
                    && $this->initializationException !== null
                ) {
                    return;
                }
                App::setAppThread(new AppThread($pluginAppGraphQLServerName, $pluginAppGraphQLServerContext));
                if ($pluginAppGraphQLServerName === PluginAppGraphQLServerNames::EXTERNAL) {
                    App::setMainAppThread(App::getAppThread());
                }
                $hookManager = new HookManager();
                /**
                 * Boot the external GraphQL server only after the
                 * WordPress hooks have triggered, but the internal
                 * GraphQL server immediately (as by then all those
                 * hooks will have been triggered, and so it'd not
                 * be initialized)
                 */
                $isInternalGraphQLServer = $pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL;
                App::initialize(
                    $isInternalGraphQLServer
                        ? new ImmediateAppLoader()
                        : new WPDeferredAppLoader(),
                    $isInternalGraphQLServer
                        ? new AppThreadHookManagerWrapper($hookManager)
                        : $hookManager,
                    null,
                    $isInternalGraphQLServer
                        ? new InternalGraphQLServerContainerBuilderFactory($pluginAppGraphQLServerContext)
                        : null,
                    $isInternalGraphQLServer
                        ? new InternalGraphQLServerSystemContainerBuilderFactory($pluginAppGraphQLServerContext)
                        : null
                );
            },
            PluginLifecyclePriorities::INITIALIZE_APP,
            2
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->initialize();
            },
            PluginLifecyclePriorities::INITIALIZE_PLUGIN
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                do_action(PluginLifecycleHooks::INITIALIZE_EXTENSION);
            },
            PluginLifecyclePriorities::INITIALIZE_EXTENSIONS
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->initializeModules();
            },
            PluginLifecyclePriorities::CONFIGURE_COMPONENTS
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            /**
             * @var array<string,mixed> $pluginAppGraphQLServerContext
             */
            function (string $pluginAppGraphQLServerName, array $pluginAppGraphQLServerContext): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->bootSystem($pluginAppGraphQLServerName, $pluginAppGraphQLServerContext);
            },
            PluginLifecyclePriorities::BOOT_SYSTEM,
            2
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->configure();
            },
            PluginLifecyclePriorities::CONFIGURE_PLUGIN
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                do_action(PluginLifecycleHooks::CONFIGURE_EXTENSION);
            },
            PluginLifecyclePriorities::CONFIGURE_EXTENSIONS
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (string $pluginAppGraphQLServerName): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->bootApplication($pluginAppGraphQLServerName);
            },
            PluginLifecyclePriorities::BOOT_APPLICATION
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                $this->boot();
            },
            PluginLifecyclePriorities::BOOT_PLUGIN
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (): void {
                if ($this->initializationException !== null) {
                    return;
                }
                do_action(PluginLifecycleHooks::BOOT_EXTENSION);
            },
            PluginLifecyclePriorities::BOOT_EXTENSIONS
        );
        add_action(
            PluginAppHooks::INITIALIZE_APP,
            function (string $pluginAppGraphQLServerName): void {
                $this->handleInitializationException($pluginAppGraphQLServerName);
            },
            PHP_INT_MAX
        );
    }

    /**
     * Initialize the components
     */
    public function initializeModules(): void
    {
        App::getAppLoader()->initializeModules();

        /**
         * After initialized, and before booting,
         * allow the components to inject their own configuration
         */
        $this->configureComponents();
        do_action(PluginLifecycleHooks::CONFIGURE_EXTENSION_COMPONENTS);
    }

    /**
     * Boot the system
     *
     * @param array<string,mixed> $pluginAppGraphQLServerContext
    */
    public function bootSystem(
        string $pluginAppGraphQLServerName,
        array $pluginAppGraphQLServerContext
    ): void {
        // If the service container has an error, Symfony DI will throw an exception
        try {
            // Boot all PoP components, from this plugin and all extensions
            $appLoader = App::getAppLoader();
            $appLoader->setContainerCacheConfiguration(
                $this->pluginInitializationConfiguration->getContainerCacheConfiguration(
                    $pluginAppGraphQLServerName,
                    $pluginAppGraphQLServerContext
                )
            );
            $appLoader->bootSystem();

            // Custom logic
            $this->doBootSystem();
        } catch (Exception $e) {
            $this->initializationException = $e;
        }
    }

    /**
     * Custom function to boot the system. Override if needed
     */
    protected function doBootSystem(): void
    {
    }

    /**
     * Boot the application
     */
    public function bootApplication(string $pluginAppGraphQLServerName): void
    {
        // If the service container has an error, Symfony DI will throw an exception
        try {
            // Boot all PoP components, from this plugin and all extensions
            $appLoader = App::getAppLoader();
            $appLoader->bootApplication();

            /**
             * After booting the application, we can access the Application
             * Container services.
             *
             * ------------------------------------------------------------
             *
             * For the InternalGraphQLServer: explicitly set the required
             * state to execute GraphQL queries.
             *
             * For the Standard GraphQL Server there is no need, as it will
             * already produce this state from the AppStateProvider.
             *
             * @see layers/GatoGraphQLForWP/plugins/gatographql/src/State/AbstractGraphQLEndpointExecuterAppStateProvider.php
             *
             * Please notice: Setting the AppState as needed by GraphQL here
             * means that the InternalGraphQLServer is configured to always
             * process a GraphQL request, independently of what variables were
             * actually set in the request.
             *
             * But that's not the case for the standard server, which can then
             * also process other responses too (eg: it supports ?datastructure=rest).
             */
            if ($pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL) {
                $graphQLRequestAppState = $this->getGraphQLServerAppStateProviderService()->getGraphQLRequestAppState();
                $appLoader->setInitialAppState($graphQLRequestAppState);
            }

            $appLoader->bootApplicationModules();

            // Custom logic
            $this->doBootApplication();
        } catch (Exception $e) {
            $this->initializationException = $e;
        }
    }

    protected function getGraphQLServerAppStateProviderService(): GraphQLServerAppStateProviderServiceInterface
    {
        /** @var GraphQLServerAppStateProviderServiceInterface */
        return App::getContainer()->get(GraphQLServerAppStateProviderServiceInterface::class);
    }

    /**
     * Custom function to boot the application. Override if needed
     */
    protected function doBootApplication(): void
    {
    }

    /**
     * If in development, throw the exception.
     * If in production, show the error as an admin notice.
     */
    protected function handleInitializationException(string $pluginAppGraphQLServerName): void
    {
        if (
            $this->initializationException !== null
            && RootEnvironment::isApplicationEnvironmentDev()
        ) {
            throw $this->initializationException;
        }

        /**
         * Add the admin_notice error only once, by the Main AppThread
         */
        if ($pluginAppGraphQLServerName === PluginAppGraphQLServerNames::INTERNAL) {
            return;
        }

        add_action(
            'admin_notices',
            function (): void {
                if ($this->initializationException === null) {
                    return;
                }

                /** @var Exception */
                $initializationException = $this->initializationException;

                $errorMessage = sprintf(
                    '%s%s',
                    __('<p><em>(This message is visible only by the admin.)</em></p>', 'gatographql'),
                    sprintf(
                        __('<p>Something went wrong initializing plugin <strong>%s</strong> (so it has not been loaded):</p><code>%s</code><p>Stack trace:</p><pre>%s</pre>', 'gatographql'),
                        $this->pluginName,
                        $initializationException->getMessage(),
                        $initializationException->getTraceAsString()
                    )
                );
                $adminNotice_safe = sprintf(
                    '<div class="notice notice-error">%s</div>',
                    $errorMessage
                );
                echo $adminNotice_safe;
            }
        );
    }

    /**
     * Plugin's booting
     */
    public function boot(): void
    {
        parent::boot();

        /**
         * The plugin is booted once per AppThread, but WordPress hooks
         * are global to the request
         */
        if (!App::isMainAppThread()) {
            return;
        }

        add_filter(
            'admin_body_class',
            function (string $classes): string {
                $commercialExtensionActivatedLicenseObjectProperties = SettingsHelpers::getCommercialExtensionActivatedLicenseObjectProperties();
                foreach ($commercialExtensionActivatedLicenseObjectProperties as $extensionSlug => $extensionCommercialExtensionActivatedLicenseObjectProperties) {
                    if ($extensionCommercialExtensionActivatedLicenseObjectProperties->status !== LicenseStatus::ACTIVE) {
                        continue;
                    }
                    // The extension is registered and active!
                    return $classes . ' is-gatographql-customer';
                }
                return $classes;
            }
        );
    }

    public function getPluginWebsiteURL(): string
    {
        return $this->getPluginDomainURL();
    }
}
