<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Container\CompilerPasses;

use GatoGraphQL\GatoGraphQL\Registries\SettingsTabRegistryInterface;
use GatoGraphQL\GatoGraphQL\Services\SettingsTabs\SettingsTabInterface;
use PoP\Root\Container\CompilerPasses\AbstractInjectServiceIntoRegistryCompilerPass;

class RegisterSettingsTabCompilerPass extends AbstractInjectServiceIntoRegistryCompilerPass
{
    protected function getRegistryServiceDefinition(): string
    {
        return SettingsTabRegistryInterface::class;
    }
    protected function getServiceClass(): string
    {
        return SettingsTabInterface::class;
    }
    protected function getRegistryMethodCallName(): string
    {
        return 'addSettingsTab';
    }
}
