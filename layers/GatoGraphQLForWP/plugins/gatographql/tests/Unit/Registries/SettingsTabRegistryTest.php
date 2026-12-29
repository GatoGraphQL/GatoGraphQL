<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Unit\Registries;

use GatoGraphQL\GatoGraphQL\Registries\SettingsTabRegistry;
use GatoGraphQL\GatoGraphQL\Services\SettingsTabs\SettingsTabInterface;
use PHPUnit\Framework\TestCase;

use function array_keys;

class SettingsTabRegistryTest extends TestCase
{
    public function testTheTabsAreOrderedByPriority(): void
    {
        $registry = new SettingsTabRegistry();
        $this->assertSame([], $registry->getSettingsTabs());

        $registry->addSettingsTab($this->createSettingsTab('last', 5));
        $registry->addSettingsTab($this->createSettingsTab('second', 10));
        $registry->addSettingsTab($this->createSettingsTab('first', 20));
        $registry->addSettingsTab($this->createSettingsTab('third', 10));

        $this->assertSame(['first', 'second', 'third', 'last'], array_keys($registry->getSettingsTabs()));
    }

    private function createSettingsTab(string $id, int $priority): SettingsTabInterface
    {
        $settingsTab = $this->createStub(SettingsTabInterface::class);
        $settingsTab->method('getID')->willReturn($id);
        $settingsTab->method('getPriority')->willReturn($priority);
        return $settingsTab;
    }
}
