<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Container\CompilerPasses;

use GatoGraphQL\GatoGraphQL\Registries\PermissionRegistryInterface;
use GatoGraphQL\GatoGraphQL\Security\Permissions\PermissionInterface;
use PoP\Root\Container\CompilerPasses\AbstractInjectServiceIntoRegistryCompilerPass;

class RegisterPermissionCompilerPass extends AbstractInjectServiceIntoRegistryCompilerPass
{
    protected function getRegistryServiceDefinition(): string
    {
        return PermissionRegistryInterface::class;
    }
    protected function getServiceClass(): string
    {
        return PermissionInterface::class;
    }
    protected function getRegistryMethodCallName(): string
    {
        return 'addPermission';
    }
}
