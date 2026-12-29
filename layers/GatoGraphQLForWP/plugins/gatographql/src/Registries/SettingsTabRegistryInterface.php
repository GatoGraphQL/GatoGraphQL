<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Registries;

use GatoGraphQL\GatoGraphQL\Services\SettingsTabs\SettingsTabInterface;

interface SettingsTabRegistryInterface
{
    public function addSettingsTab(SettingsTabInterface $settingsTab): void;

    /**
     * @return array<string,SettingsTabInterface> Under their ID, ordered by priority
     */
    public function getSettingsTabs(): array;
}
