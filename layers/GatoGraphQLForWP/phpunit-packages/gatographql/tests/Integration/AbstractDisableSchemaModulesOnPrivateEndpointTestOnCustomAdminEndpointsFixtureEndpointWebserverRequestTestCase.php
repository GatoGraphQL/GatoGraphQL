<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use function sprintf;

abstract class AbstractDisableSchemaModulesOnPrivateEndpointTestOnCustomAdminEndpointsFixtureEndpointWebserverRequestTestCase extends AbstractDisableSchemaModulesOnPrivateEndpointsFixtureEndpointWebserverRequestTestCase
{
    protected static function getEndpoint(): string
    {
        return sprintf(
            'wp-admin/edit.php?page=gatographql&action=run_query&endpoint_group=%s',
            static::getAdminEndpointGroup()
        );
    }

    abstract protected static function getAdminEndpointGroup(): string;
}
