<?php

declare(strict_types=1);

namespace PoPSchema\DirectiveCommons\Module;

use PoP\Root\Module\AbstractModule;
use PoP\GraphQLParser\Module;
use PoP\GraphQLParser\Environment;

abstract class AbstractEnableDynamicVariablesModule extends AbstractModule
{
    /**
     * These environment variables must be `true` for "passOnwardsAs" to work
     *
     * @param array<string,mixed> $moduleClassConfiguration
     */
    public function customizeModuleClassConfiguration(
        array &$moduleClassConfiguration
    ): void {
        parent::customizeModuleClassConfiguration($moduleClassConfiguration);
        $moduleClassConfiguration[Module::class][Environment::ENABLE_DYNAMIC_VARIABLES] = true;
    }
}
