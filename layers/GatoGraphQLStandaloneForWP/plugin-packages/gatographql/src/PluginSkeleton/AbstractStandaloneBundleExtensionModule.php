<?php

declare(strict_types=1);

namespace GatoGraphQLStandalone\GatoGraphQL\PluginSkeleton;

use GatoGraphQL\GatoGraphQL\PluginSkeleton\AbstractBundleExtensionModule;
use PoP\Root\Module\ModuleInterface;
use GatoGraphQLStandalone\GatoGraphQL\Module;

use function array_merge;

abstract class AbstractStandaloneBundleExtensionModule extends AbstractBundleExtensionModule
{
    /**
     * @return array<class-string<ModuleInterface>>
     */
    public function getDependedModuleClasses(): array
    {
        return array_merge(
            parent::getDependedModuleClasses(),
            [
                Module::class,
            ]
        );
    }
}
