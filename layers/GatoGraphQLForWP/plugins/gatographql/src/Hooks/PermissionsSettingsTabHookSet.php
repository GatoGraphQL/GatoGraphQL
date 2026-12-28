<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Hooks;

use GatoGraphQL\GatoGraphQL\Services\SettingsTabs\PermissionsSettingsTab;
use PoP\Root\Hooks\AbstractHookSet;

use function add_action;

class PermissionsSettingsTabHookSet extends AbstractHookSet
{
    private ?PermissionsSettingsTab $permissionsSettingsTab = null;

    final protected function getPermissionsSettingsTab(): PermissionsSettingsTab
    {
        if ($this->permissionsSettingsTab === null) {
            /** @var PermissionsSettingsTab */
            $permissionsSettingsTab = $this->instanceManager->getInstance(PermissionsSettingsTab::class);
            $this->permissionsSettingsTab = $permissionsSettingsTab;
        }
        return $this->permissionsSettingsTab;
    }

    protected function init(): void
    {
        $permissionsSettingsTab = $this->getPermissionsSettingsTab();
        add_action(
            'admin_post_' . $permissionsSettingsTab->getStoreGrantsActionName(),
            $permissionsSettingsTab->storeGrants(...)
        );
        add_action(
            'admin_post_' . $permissionsSettingsTab->getAddUserActionName(),
            $permissionsSettingsTab->addUser(...)
        );
    }
}
