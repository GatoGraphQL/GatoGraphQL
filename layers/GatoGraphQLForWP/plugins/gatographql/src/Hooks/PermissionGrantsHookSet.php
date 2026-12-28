<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Hooks;

use GatoGraphQL\GatoGraphQL\Registries\PermissionRegistryInterface;
use GatoGraphQL\GatoGraphQL\Security\PermissionManagerInterface;
use GatoGraphQL\GatoGraphQL\StaticHelpers\PermissionGrantHelpers;
use WP_User;

use function add_action;
use function add_filter;
use function array_keys;
use function is_multisite;
use function is_user_member_of_blog;

/**
 * Give each user the permissions granted to them or to their roles,
 * when WordPress checks a capability. Neither the roles nor the users
 * are modified.
 */
class PermissionGrantsHookSet extends AbstractMainAppThreadHookSet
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
        add_action('remove_user_from_blog', $this->removeGrantsOfUser(...));
        add_action('deleted_user', $this->removeGrantsOfUser(...));
    }

    /**
     * Otherwise, the user would have them again when somebody adds them
     * back to the site
     */
    public function removeGrantsOfUser(int|string $userID): void
    {
        $permissionManager = $this->getPermissionManager();
        $grants = $permissionManager->getGrants();
        if (!isset($grants[PermissionGrantHelpers::USERS][(int) $userID])) {
            return;
        }
        unset($grants[PermissionGrantHelpers::USERS][(int) $userID]);
        $permissionManager->storeGrants($grants);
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
        /**
         * On a multisite, the users that are not members of the site can
         * still log in to it, so ignore what somebody granted them
         */
        $userID = is_multisite() && !is_user_member_of_blog($user->ID) ? 0 : $user->ID;
        return PermissionGrantHelpers::addGrantedCapabilities(
            $userCapabilities,
            $permissionCapabilities,
            $user->roles,
            $userID,
            $this->getPermissionManager()->getGrants(),
        );
    }
}
