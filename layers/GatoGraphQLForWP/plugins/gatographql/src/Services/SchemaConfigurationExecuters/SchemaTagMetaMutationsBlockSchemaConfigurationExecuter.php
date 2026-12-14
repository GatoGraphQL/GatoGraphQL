<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\SchemaConfigurationExecuters;

use PoPCMSSchema\TagMetaMutations\Module;
use PoPCMSSchema\TagMetaMutations\Environment;

class SchemaTagMetaMutationsBlockSchemaConfigurationExecuter extends AbstractSchemaMutationsBlockSchemaConfigurationExecuter
{
    public function getHookModuleClass(): string
    {
        return Module::class;
    }

    public function getHookUsePayloadableEnvironmentClass(): string
    {
        return Environment::USE_PAYLOADABLE_TAG_META_MUTATIONS;
    }

    public function getHookAddFieldsToQueryPayloadableEnvironmentClass(): string
    {
        return Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_TAG_META_MUTATIONS;
    }
}
