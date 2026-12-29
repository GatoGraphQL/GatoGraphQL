<?php

declare(strict_types=1);

namespace GraphQLByPoP\GraphQLServer\Unit;

use PoP\Root\Module\ModuleInterface;
use PoP\ComponentModel\Module;
use PoP\ComponentModel\Environment;

abstract class AbstractAddResponsePathToErrorsFixtureQueryExecutionGraphQLServerTestCase extends AbstractEnabledDisabledFixtureQueryExecutionGraphQLServerTestCase
{
    protected static function getFixtureFolder(): string
    {
        return __DIR__ . '/fixture-add-response-path-to-errors';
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
                    Environment::ADD_RESPONSE_PATH_TO_ERRORS => static::isEnabled(),
                ],
            ]
        ];
    }
}
