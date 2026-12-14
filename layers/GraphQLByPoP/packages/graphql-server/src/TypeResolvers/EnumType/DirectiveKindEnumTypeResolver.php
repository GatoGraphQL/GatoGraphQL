<?php

declare(strict_types=1);

namespace GraphQLByPoP\GraphQLServer\TypeResolvers\EnumType;

use PoP\ComponentModel\Directives\DirectiveKinds;
use PoP\ComponentModel\Feedback\ObjectTypeFieldResolutionFeedbackStore;
use PoP\GraphQLParser\Module;
use PoP\GraphQLParser\ModuleConfiguration;
use PoP\GraphQLParser\Spec\Parser\Ast\AstInterface;
use PoP\Root\App;
use stdClass;

use function array_merge;
use function is_string;
use function strtolower;
use function strtoupper;

class DirectiveKindEnumTypeResolver extends AbstractIntrospectionEnumTypeResolver
{
    public function getTypeName(): string
    {
        return 'DirectiveKindEnum';
    }

    /**
     * @return string[]
     */
    public function getEnumValues(): array
    {
        /** @var ModuleConfiguration */
        $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
        return array_merge(
            [
                DirectiveKinds::QUERY,
                DirectiveKinds::SCHEMA,
            ],
            $moduleConfiguration->enableComposableDirectives() ? [
                DirectiveKinds::INDEXING,
            ] : [],
        );
    }

    /**
     * Convert the DirectiveKind enum from UPPERCASE as input, to lowercase
     * as defined in DirectiveKinds.php
     */
    public function coerceValue(
        string|int|float|bool|stdClass $inputValue,
        AstInterface $astNode,
        ObjectTypeFieldResolutionFeedbackStore $objectTypeFieldResolutionFeedbackStore,
    ): string|int|float|bool|object|null {
        // Validate type first
        if (!is_string($inputValue)) {
            return parent::coerceValue($inputValue, $astNode, $objectTypeFieldResolutionFeedbackStore);
        }
        return parent::coerceValue(strtolower($inputValue), $astNode, $objectTypeFieldResolutionFeedbackStore);
    }

    /**
     * Convert back from lowercase to UPPERCASE
     *
     * @return string|int|float|bool|mixed[]|stdClass
     */
    public function serialize(string|int|float|bool|object $scalarValue): string|int|float|bool|array|stdClass
    {
        /** @var string $scalarValue */
        return strtoupper($scalarValue);
    }
}
