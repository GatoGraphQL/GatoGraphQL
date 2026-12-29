<?php

declare(strict_types=1);

namespace GraphQLByPoP\GraphQLServer\Unit;

use PoP\Root\Module\ModuleInterface;
use PoP\ComponentModel\Module;
use PoP\ComponentModel\Environment;

abstract class AbstractReturnNoDataOnRequestErrorsFixtureQueryExecutionGraphQLServerTestCase extends AbstractEnabledDisabledFixtureQueryExecutionGraphQLServerTestCase
{
    protected static function getFixtureFolder(): string
    {
        return __DIR__ . '/fixture-return-no-data-on-request-errors';
    }

    /**
     * @return array<class-string<ModuleInterface>,array<string,mixed>>
     */
    protected static function getGraphQLServerModuleClassConfiguration(): array
    {
        return [
            ...parent::getGraphQLServerModuleClassConfiguration(),
            ...[
                Module::class => [
                    Environment::RETURN_NO_DATA_ON_REQUEST_ERRORS => static::isEnabled(),
                ],
            ]
        ];
    }
}
