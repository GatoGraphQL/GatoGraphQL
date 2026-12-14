<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Unit\Faker\Upstream\GraphQLServer;

use PoP\Root\Module\ModuleInterface;
use GraphQLByPoP\GraphQLServer\Module;
use GraphQLByPoP\GraphQLServer\Environment;

abstract class AbstractExposeGlobalFieldsInRootTypeOnlyInGraphQLSchemaWithNestedMutationsFixtureQueryExecutionGraphQLServerTestCase extends AbstractExposeGlobalFieldsInRootTypeOnlyInGraphQLSchemaFixtureQueryExecutionGraphQLServerTestCase
{
    protected static function getFixtureFolder(): string
    {
        return __DIR__ . '/fixture-expose-global-fields-in-root-type-only-in-graphql-schema-with-nested-mutations';
    }

    /**
     * @return array<class-string<ModuleInterface>,array<string,mixed>>
     */
    protected static function getGraphQLServerModuleClassConfiguration(): array
    {
        $graphQLServerModuleClassConfiguration = parent::getGraphQLServerModuleClassConfiguration();
        $graphQLServerModuleClassConfiguration[Module::class][Environment::ENABLE_NESTED_MUTATIONS] = true;
        return $graphQLServerModuleClassConfiguration;
    }
}
