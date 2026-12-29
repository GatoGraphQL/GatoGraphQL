<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Security\Permissions;

/**
 * Something in the plugin that an administrator can let others do,
 * by granting them the capability to some role or user
 */
interface PermissionInterface
{
    public function getCapability(): string;

    public function getName(): string;

    public function getDescription(): string;

    /**
     * The permissions are listed by priority, higher first
     */
    public function getPriority(): int;

    /**
     * Whether some of the settings need this permission, so that
     * whoever holds it can open the Settings page
     */
    public function givesAccessToSettings(): bool;
}
