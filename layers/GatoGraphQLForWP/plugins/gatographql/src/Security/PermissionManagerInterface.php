<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Security;

interface PermissionManagerInterface
{
    /**
     * @return array{roles:array<string,string[]>,users:array<int,string[]>} The capabilities granted to each role and user
     */
    public function getGrants(): array;

    /**
     * Whether the grants were ever stored, even if there are none
     */
    public function hasStoredGrants(): bool;

    /**
     * @param array{roles:array<string,string[]>,users:array<int,string[]>} $grants
     */
    public function storeGrants(array $grants): void;

    /**
     * The capability to register the plugin's menu with: that of some
     * permission that the current user holds, or otherwise the one passed
     */
    public function getMenuCapability(string $defaultCapability): string;

    /**
     * The capability to open the Settings page: "manage_options", or
     * that of some permission that the current user holds, if there are
     * settings that need it
     */
    public function getSettingsPageCapability(): string;

    /**
     * The capability to see and change a setting, or, without an option,
     * to see the texts in the section of the module
     */
    public function getSettingCapability(string $module, ?string $option = null): string;

    /**
     * Leave only the settings that the current user can change
     *
     * @param array<array<string,mixed>> $settingsItems
     * @return array<array<string,mixed>>
     */
    public function filterSettingsItems(array $settingsItems): array;

    /**
     * The capability to save the form with these settings: that of some
     * setting that the current user can change, or "manage_options"
     *
     * @param array<array<string,mixed>> $settingsItems
     */
    public function getSettingsFormCapability(array $settingsItems): string;
}
