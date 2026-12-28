<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Security;

use GatoGraphQL\GatoGraphQL\App;
use GatoGraphQL\GatoGraphQL\Constants\HookNames;
use GatoGraphQL\GatoGraphQL\ModuleSettings\Properties;
use GatoGraphQL\GatoGraphQL\Registries\PermissionRegistryInterface;
use GatoGraphQL\GatoGraphQL\Settings\OptionNamespacerInterface;
use GatoGraphQL\GatoGraphQL\Settings\Options;
use GatoGraphQL\GatoGraphQL\StaticHelpers\PermissionGrantHelpers;
use PoP\Root\Services\AbstractBasicService;

use function array_filter;
use function array_values;
use function current_user_can;
use function get_option;
use function update_option;

class PermissionManager extends AbstractBasicService implements PermissionManagerInterface
{
    private ?PermissionRegistryInterface $permissionRegistry = null;
    private ?OptionNamespacerInterface $optionNamespacer = null;

    final protected function getPermissionRegistry(): PermissionRegistryInterface
    {
        if ($this->permissionRegistry === null) {
            /** @var PermissionRegistryInterface */
            $permissionRegistry = $this->instanceManager->getInstance(PermissionRegistryInterface::class);
            $this->permissionRegistry = $permissionRegistry;
        }
        return $this->permissionRegistry;
    }
    final protected function getOptionNamespacer(): OptionNamespacerInterface
    {
        if ($this->optionNamespacer === null) {
            /** @var OptionNamespacerInterface */
            $optionNamespacer = $this->instanceManager->getInstance(OptionNamespacerInterface::class);
            $this->optionNamespacer = $optionNamespacer;
        }
        return $this->optionNamespacer;
    }

    /**
     * @return array{roles:array<string,string[]>,users:array<int,string[]>}
     */
    public function getGrants(): array
    {
        return PermissionGrantHelpers::normalizeGrants(get_option($this->getOptionName(), []));
    }

    public function hasStoredGrants(): bool
    {
        return get_option($this->getOptionName()) !== false;
    }

    /**
     * @param array{roles:array<string,string[]>,users:array<int,string[]>} $grants
     */
    public function storeGrants(array $grants): void
    {
        update_option($this->getOptionName(), PermissionGrantHelpers::normalizeGrants($grants));
    }

    protected function getOptionName(): string
    {
        return $this->getOptionNamespacer()->namespaceOption(Options::PERMISSION_GRANTS);
    }

    public function getMenuCapability(string $defaultCapability): string
    {
        if (current_user_can($defaultCapability)) {
            return $defaultCapability;
        }
        foreach ($this->getPermissionRegistry()->getPermissions() as $capability => $permission) {
            if (current_user_can($capability)) {
                return $capability;
            }
        }
        return $defaultCapability;
    }

    public function getSettingsPageCapability(): string
    {
        if (current_user_can('manage_options')) {
            return 'manage_options';
        }
        foreach ($this->getPermissionRegistry()->getPermissions() as $capability => $permission) {
            if ($permission->givesAccessToSettings() && current_user_can($capability)) {
                return $capability;
            }
        }
        return 'manage_options';
    }

    public function getSettingCapability(string $module, ?string $option = null): string
    {
        /** @var string */
        return App::applyFilters(
            HookNames::SETTING_CAPABILITY,
            'manage_options',
            $module,
            $option,
        );
    }

    /**
     * @param array<array<string,mixed>> $settingsItems
     * @return array<array<string,mixed>>
     */
    public function filterSettingsItems(array $settingsItems): array
    {
        if (current_user_can('manage_options')) {
            return $settingsItems;
        }
        $filteredSettingsItems = [];
        foreach ($settingsItems as $settingsItem) {
            /** @var string */
            $module = $settingsItem['module'];
            /** @var array<array<string,mixed>> */
            $itemSettings = $settingsItem['settings'];
            $settingsItem['settings'] = array_values(array_filter(
                $itemSettings,
                fn (array $itemSetting): bool => current_user_can(
                    $this->getSettingCapability($module, $itemSetting[Properties::INPUT] ?? null)
                )
            ));
            if ($settingsItem['settings'] === []) {
                continue;
            }
            $filteredSettingsItems[] = $settingsItem;
        }
        return $filteredSettingsItems;
    }

    /**
     * @param array<array<string,mixed>> $settingsItems
     */
    public function getSettingsFormCapability(array $settingsItems): string
    {
        if (current_user_can('manage_options')) {
            return 'manage_options';
        }
        foreach ($settingsItems as $settingsItem) {
            /** @var string */
            $module = $settingsItem['module'];
            /** @var array<array<string,mixed>> */
            $itemSettings = $settingsItem['settings'];
            foreach ($itemSettings as $itemSetting) {
                /** @var string|null */
                $option = $itemSetting[Properties::INPUT] ?? null;
                // No option => it is a label
                if ($option === null) {
                    continue;
                }
                $capability = $this->getSettingCapability($module, $option);
                if (current_user_can($capability)) {
                    return $capability;
                }
            }
        }
        return 'manage_options';
    }
}
