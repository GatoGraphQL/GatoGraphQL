<?php

declare(strict_types=1);

namespace PoPCMSSchema\Meta\FieldResolvers\ObjectType;

use PoP\ComponentModel\Feedback\ObjectTypeFieldResolutionFeedbackStore;
use PoP\ComponentModel\QueryResolution\FieldDataAccessorInterface;
use PoP\ComponentModel\TypeResolvers\ObjectType\ObjectTypeResolverInterface;
use stdClass;

use function array_values;
use function array_intersect;
use function array_diff;

trait EntityObjectTypeFieldResolverTrait
{
    /**
     * @param string[] $metaKeys
     * @return string[]
     */
    public function resolveMetaKeysValue(
        array $metaKeys,
        ObjectTypeResolverInterface $objectTypeResolver,
        object $object,
        FieldDataAccessorInterface $fieldDataAccessor,
        ObjectTypeFieldResolutionFeedbackStore $objectTypeFieldResolutionFeedbackStore,
    ): array {
        /** @var stdClass|null */
        $filter = $fieldDataAccessor->getValue('filter');
        if ($filter === null) {
            return $metaKeys;
        }
        if (isset($filter->include)) {
            /** @var string[] */
            $include = $filter->include;
            $metaKeys = array_values(array_intersect($metaKeys, $include));
        }
        if (isset($filter->exclude)) {
            /** @var string[] */
            $exclude = $filter->exclude;
            $metaKeys = array_values(array_diff($metaKeys, $exclude));
        }
        return $metaKeys;
    }
}
