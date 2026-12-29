<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\ModuleResolvers\Extensions;

use GatoGraphQL\GatoGraphQL\App;
use GatoGraphQL\GatoGraphQL\ContentProcessors\BundleExtensionPluginMarkdownContentRetrieverTrait;
use GatoGraphQL\GatoGraphQL\Module;
use GatoGraphQL\GatoGraphQL\ModuleConfiguration;
use GatoGraphQL\GatoGraphQL\PluginApp;
use GatoGraphQL\GatoGraphQL\Services\ModuleTypeResolvers\ModuleTypeResolver;

use function sprintf;
use function array_map;

/**
 * Container modules to display documentation for extensions
 * in the Extensions page.
 */
abstract class AbstractBundleExtensionModuleResolver extends AbstractExtensionModuleResolver implements BundleExtensionModuleResolverInterface
{
    use BundleExtensionPluginMarkdownContentRetrieverTrait;

    /**
     * The type of the module doesn't really matter,
     * as these modules are all hidden anyway
     */
    public function getModuleType(string $module): string
    {
        return ModuleTypeResolver::BUNDLE_EXTENSION;
    }

    public function getWebsiteURL(string $module): string
    {
        /** @var ModuleConfiguration */
        $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
        return sprintf(
            '%s/%s',
            $moduleConfiguration->getGatoGraphQLBundlesPageURL(),
            $this->getSlug($module)
        );
    }

    public function getLogoURL(string $module): string
    {
        $mainPlugin = PluginApp::getMainPlugin();
        $pluginURL = $mainPlugin->getPluginURL();
        return $pluginURL . 'assets/img/logos/GatoGraphQL-logo-back-long.png';
    }

    public function getGatoGraphQLExtensionSlug(string $module): string
    {
        return $this->doesGatoGraphQLExtensionSlugAppendBundleSuffix($module)
            ? parent::getGatoGraphQLExtensionSlug($module) . '-bundle'
            : parent::getGatoGraphQLExtensionSlug($module);
    }

    protected function doesGatoGraphQLExtensionSlugAppendBundleSuffix(string $module): bool
    {
        return false;
    }

    /**
     * @return string[]
     */
    final public function getGatoGraphQLBundledExtensionSlugs(string $module): array
    {
        return array_map(
            $this->addGatoGraphQLPrefixToExtensionSlug(...),
            $this->getBundledExtensionSlugs($module)
        );
    }

    /**
     * @return string[]
     */
    final public function getGatoGraphQLBundledBundleExtensionSlugs(string $module): array
    {
        return array_map(
            fn (string $bundleExtensionSlug) => $this->addGatoGraphQLPrefixToExtensionSlug($bundleExtensionSlug) . '-bundle',
            $this->getBundledBundleExtensionSlugs($module)
        );
    }

    /**
     * @return string[]
     */
    final public function getBundledExtensionSlugs(string $module): array
    {
        return array_map(
            fn (string $extensionModule) => $this->getModuleRegistry()->getModuleResolver($extensionModule)->getSlug($extensionModule),
            $this->getBundledExtensionModules($module)
        );
    }

    /**
     * @return string[]
     */
    final public function getBundledBundleExtensionSlugs(string $module): array
    {
        return array_map(
            fn (string $extensionModule) => $this->getModuleRegistry()->getModuleResolver($extensionModule)->getSlug($extensionModule),
            $this->getBundledBundleExtensionModules($module)
        );
    }
}
