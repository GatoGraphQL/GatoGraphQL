<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Registries;

use GatoGraphQL\GatoGraphQL\Security\Permissions\PermissionInterface;

use function uasort;

class PermissionRegistry implements PermissionRegistryInterface
{
    /**
     * @var array<string,PermissionInterface>
     */
    protected array $permissions = [];

    public function addPermission(PermissionInterface $permission): void
    {
        $this->permissions[$permission->getCapability()] = $permission;
        uasort(
            $this->permissions,
            fn (PermissionInterface $a, PermissionInterface $b): int => $b->getPriority() <=> $a->getPriority()
        );
    }

    /**
     * @return array<string,PermissionInterface>
     */
    public function getPermissions(): array
    {
        return $this->permissions;
    }
}
