<?php

declare(strict_types=1);

namespace GatoGraphQLStandalone\GatoGraphQL\Overrides\Upstream\Services\MenuPageAttachers;

use GatoGraphQL\GatoGraphQL\Services\MenuPageAttachers\BottomMenuPageAttacher as UpstreamBottomMenuPageAttacher;

use function add_action;
use function current_user_can;
use function remove_menu_page;

use const PHP_INT_MAX;

class BottomMenuPageAttacher extends UpstreamBottomMenuPageAttacher
{
    public function initialize(): void
    {
        parent::initialize();

        add_action('admin_menu', $this->maybeRemoveSettingsPageFromMenu(...), PHP_INT_MAX);
    }

    /**
     * Standalone plugins: The plugin's menu opens the Settings page.
     * If the current user can't open it, WordPress still adds a first
     * entry to it, with the same name as the plugin. Remove that entry,
     * and the whole menu when the user can't open any other page.
     */
    public function maybeRemoveSettingsPageFromMenu(): void
    {
        if (current_user_can($this->getSettingsMenuPage()->getRequiredCapability())) {
            return;
        }

        global $submenu;
        $menuName = $this->getMenuName();
        foreach ($submenu[$menuName] ?? [] as $index => $submenuItem) {
            if ($submenuItem[2] !== $menuName) {
                continue;
            }
            unset($submenu[$menuName][$index]);
        }
        if (($submenu[$menuName] ?? []) === []) {
            remove_menu_page($menuName);
        }
    }
}
