<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Hooks;

use GatoGraphQL\GatoGraphQL\Registries\PermissionRegistryInterface;
use GatoGraphQL\GatoGraphQL\Security\PermissionManagerInterface;
use GatoGraphQL\GatoGraphQL\StaticHelpers\PermissionGrantHelpers;
use PoP\Root\Hooks\AbstractHookSet;
use WP_User;

use function add_filter;
use function array_keys;

/**
 * Give each user the permissions granted to them or to their roles,
 * when WordPress checks a capability. Neither the roles nor the users
 * are modified.
 */
class PermissionGrantsHookSet extends AbstractHookSet
{
    private ?PermissionRegistryInterface $permissionRegistry = null;
    private ?PermissionManagerInterface $permissionManager = null;

    final protected function getPermissionRegistry(): PermissionRegistryInterface
    {
        if ($this->permissionRegistry === null) {
            /** @var PermissionRegistryInterface */
            $permissionRegistry = $this->instanceManager->getInstance(PermissionRegistryInterface::class);
            $this->permissionRegistry = $permissionRegistry;
        }
        return $this->permissionRegistry;
    }
    final protected function getPermissionManager(): PermissionManagerInterface
    {
        if ($this->permissionManager === null) {
            /** @var PermissionManagerInterface */
            $permissionManager = $this->instanceManager->getInstance(PermissionManagerInterface::class);
            $this->permissionManager = $permissionManager;
        }
        return $this->permissionManager;
    }

    protected function init(): void
    {
        add_filter('user_has_cap', $this->addGrantedCapabilities(...), 10, 4);
    }

    /**
     * @param array<string,bool> $userCapabilities
     * @param string[] $requiredCapabilities
     * @param mixed[] $args
     * @return array<string,bool>
     */
    public function addGrantedCapabilities(
        array $userCapabilities,
        array $requiredCapabilities,
        array $args,
        WP_User $user,
    ): array {
        $permissionCapabilities = array_keys($this->getPermissionRegistry()->getPermissions());
        if ($permissionCapabilities === []) {
            return $userCapabilities;
        }
        return PermissionGrantHelpers::addGrantedCapabilities(
            $userCapabilities,
            $permissionCapabilities,
            $user->roles,
            $user->ID,
            $this->getPermissionManager()->getGrants(),
        );
    }
}
