<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Security\UserAuthorizationSchemes;

use WP_User;

use function sprintf;
use function __;

abstract class AbstractByCapabilityUserAuthorizationScheme extends AbstractUserAuthorizationScheme
{
    public function getName(): string
    {
        return sprintf(
            'access_scheme-capability-%s',
            $this->getSchemaEditorAccessCapability()
        );
    }

    public function getDescription(): string
    {
        return sprintf(
            __('Users with capability: "%s"', 'gatographql'),
            $this->getSchemaEditorAccessCapability()
        );
    }

    abstract protected function getSchemaEditorAccessCapability(): string;

    public function canAccessSchemaEditor(WP_User $user): bool
    {
        return user_can($user, $this->getSchemaEditorAccessCapability());
    }

    final public function getSchemaEditorAccessMinimumRequiredCapability(): string
    {
        return $this->getSchemaEditorAccessCapability();
    }
}
