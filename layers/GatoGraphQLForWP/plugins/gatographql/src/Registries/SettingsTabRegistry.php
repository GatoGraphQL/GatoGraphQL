<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Registries;

use GatoGraphQL\GatoGraphQL\Services\SettingsTabs\SettingsTabInterface;

use function uasort;

class SettingsTabRegistry implements SettingsTabRegistryInterface
{
    /**
     * @var array<string,SettingsTabInterface>
     */
    protected array $settingsTabs = [];

    public function addSettingsTab(SettingsTabInterface $settingsTab): void
    {
        $this->settingsTabs[$settingsTab->getID()] = $settingsTab;
        uasort(
            $this->settingsTabs,
            fn (SettingsTabInterface $a, SettingsTabInterface $b): int => $b->getPriority() <=> $a->getPriority()
        );
    }

    /**
     * @return array<string,SettingsTabInterface>
     */
    public function getSettingsTabs(): array
    {
        return $this->settingsTabs;
    }
}
