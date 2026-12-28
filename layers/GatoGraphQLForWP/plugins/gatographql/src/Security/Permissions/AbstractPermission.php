<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Security\Permissions;

use PoP\Root\Services\AbstractBasicService;

abstract class AbstractPermission extends AbstractBasicService implements PermissionInterface
{
    public function getPriority(): int
    {
        return 10;
    }

    public function givesAccessToSettings(): bool
    {
        return false;
    }
}
