<?php

declare(strict_types=1);

namespace PoPWPSchema\Comments\Overrides\TypeResolvers\EnumType;

use PoPCMSSchema\Comments\TypeResolvers\EnumType\CommentOrderByEnumTypeResolver as UpstreamCommentOrderByEnumTypeResolver;
use PoPWPSchema\Comments\Constants\CommentOrderBy;

use function array_merge;

class CommentOrderByEnumTypeResolver extends UpstreamCommentOrderByEnumTypeResolver
{
    public function getTypeName(): string
    {
        return 'CommentOrderByEnum';
    }

    /**
     * @return string[]
     */
    public function getEnumValues(): array
    {
        return array_merge(
            parent::getEnumValues(),
            [
                CommentOrderBy::AUTHOR_EMAIL,
                CommentOrderBy::AUTHOR_IP,
                CommentOrderBy::AUTHOR_URL,
                CommentOrderBy::KARMA,
                CommentOrderBy::NONE,
            ]
        );
    }

    public function getEnumValueDescription(string $enumValue): ?string
    {
        return match ($enumValue) {
            CommentOrderBy::AUTHOR_EMAIL => $this->__('Order by author email', 'gatographql'),
            CommentOrderBy::AUTHOR_IP => $this->__('Order by author IP', 'gatographql'),
            CommentOrderBy::AUTHOR_URL => $this->__('Order by author URL', 'gatographql'),
            CommentOrderBy::KARMA => $this->__('Order by karma', 'gatographql'),
            CommentOrderBy::NONE => $this->__('Skip ordering', 'gatographql'),
            default => parent::getEnumValueDescription($enumValue),
        };
    }
}
