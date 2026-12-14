<?php

declare(strict_types=1);

namespace PoPWPSchema\Media\Overrides\TypeResolvers\EnumType;

use PoPCMSSchema\Media\TypeResolvers\EnumType\MediaItemOrderByEnumTypeResolver as UpstreamMediaItemOrderByEnumTypeResolver;
use PoPWPSchema\CustomPosts\Constants\CustomPostOrderBy;
use PoPWPSchema\CustomPosts\Overrides\TypeResolvers\EnumType\CustomPostOrderByEnumTypeResolverTrait;

use function array_search;
use function array_splice;
use function array_merge;

/**
 * Use the additional elements added to CustomPost to also add to the MediaItem,
 * since, in WordPress, a media item is a custom post
 */
class MediaItemOrderByEnumTypeResolver extends UpstreamMediaItemOrderByEnumTypeResolver
{
    use CustomPostOrderByEnumTypeResolverTrait;

    /**
     * The "type" needs not be added, since it's always "attachment" for media items
     *
     * @return string[]
     */
    public function getEnumValues(): array
    {
        $additionalMediaItemEnumValues = $this->getAdditionalCustomPostEnumStringValues();
        /** @var int */
        $pos = array_search(CustomPostOrderBy::TYPE, $additionalMediaItemEnumValues);
        array_splice($additionalMediaItemEnumValues, $pos, 1);
        return array_merge(
            parent::getEnumValues(),
            $additionalMediaItemEnumValues
        );
    }

    public function getEnumValueDescription(string $enumValue): ?string
    {
        if (($enumValueDescription = $this->getAdditionalCustomPostEnumStringValueDescription($enumValue)) !== null) {
            return $enumValueDescription;
        }
        return parent::getEnumValueDescription($enumValue);
    }
}
