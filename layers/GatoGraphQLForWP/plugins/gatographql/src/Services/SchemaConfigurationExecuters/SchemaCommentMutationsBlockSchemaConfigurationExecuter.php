<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\SchemaConfigurationExecuters;

use PoPCMSSchema\CommentMutations\Module;
use PoPCMSSchema\CommentMutations\Environment;

class SchemaCommentMutationsBlockSchemaConfigurationExecuter extends AbstractSchemaMutationsBlockSchemaConfigurationExecuter
{
    public function getHookModuleClass(): string
    {
        return Module::class;
    }

    public function getHookUsePayloadableEnvironmentClass(): string
    {
        return Environment::USE_PAYLOADABLE_COMMENT_MUTATIONS;
    }

    public function getHookAddFieldsToQueryPayloadableEnvironmentClass(): string
    {
        return Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_COMMENT_MUTATIONS;
    }
}
