<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\SettingsTabs;

/**
 * A tab in the Settings page that prints, and saves, its own content.
 *
 * The tabs with the settings of the modules are settings categories
 * instead (see SettingsCategoryResolverInterface).
 */
interface SettingsTabInterface
{
    /**
     * The ID of the tab's panel, and the `category` in the address that
     * opens the page on the tab
     */
    public function getID(): string;

    public function getName(): string;

    /**
     * The tabs are printed by priority, higher first, after the
     * settings categories
     */
    public function getPriority(): int;

    /**
     * Whether the logged-in user can see the tab
     */
    public function isShown(): bool;

    /**
     * @param string $settingsPage The slug of the page that prints the tab, to go back to it
     */
    public function print(string $settingsPage): void;
}
