<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Registries;

use GatoGraphQL\GatoGraphQL\Security\Permissions\PermissionInterface;

interface PermissionRegistryInterface
{
    public function addPermission(PermissionInterface $permission): void;

    /**
     * @return array<string,PermissionInterface> Under their capability, ordered by priority
     */
    public function getPermissions(): array;
}
