<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\SettingsTabs;

use PoP\Root\Services\AbstractBasicService;

abstract class AbstractSettingsTab extends AbstractBasicService implements SettingsTabInterface
{
    public function getPriority(): int
    {
        return 10;
    }

    public function isShown(): bool
    {
        return true;
    }
}
