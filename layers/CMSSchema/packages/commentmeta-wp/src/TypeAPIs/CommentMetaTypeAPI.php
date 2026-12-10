<?php

declare(strict_types=1);

namespace PoPCMSSchema\CommentMetaWP\TypeAPIs;

use PoPCMSSchema\CommentMeta\TypeAPIs\AbstractCommentMetaTypeAPI;
use PoPCMSSchema\MetaQueryWP\TypeAPIs\ProtectedMetaKeyResolverTrait;
use WP_Comment;

use function current_user_can;
use function get_comment_meta;
use function is_protected_meta;
use function is_object;
use function is_array;
use function array_map;
use function maybe_unserialize;
use function array_keys;

class CommentMetaTypeAPI extends AbstractCommentMetaTypeAPI
{
    use ProtectedMetaKeyResolverTrait;

    public function isMetaKeyProtected(string $key): bool
    {
        if (current_user_can('manage_options')) {
            return false;
        }
        if (!$this->isMetaKeyProtectedByCMS($key)) {
            return false;
        }
        return !$this->isMetaKeyExplicitlyAllowed($key);
    }

    protected function isMetaKeyProtectedByCMS(string $key): bool
    {
        return $this->matchesProtectedMetaKey(
            $key,
            fn (string $candidateKey): bool => is_protected_meta($candidateKey, 'comment')
        );
    }

    protected function getMetaDatabaseTableName(): string
    {
        global $wpdb;
        return $wpdb->commentmeta;
    }

    public function isMetaKeyProtectedFromReading(string $key): bool
    {
        return $this->isMetaKeyProtected($key);
    }

    /**
     * If the key is non-existent, return `null`.
     * Otherwise, return the value.
     */
    protected function doGetCommentMeta(string|int|object $commentObjectOrID, string $key, bool $single = false): mixed
    {
        if (is_object($commentObjectOrID)) {
            /** @var WP_Comment */
            $comment = $commentObjectOrID;
            $commentID = $comment->comment_ID;
        } else {
            $commentID = $commentObjectOrID;
        }

        // This function does not differentiate between a stored empty value,
        // and a non-existing key! So if empty, treat it as non-existent and return null
        $value = get_comment_meta((int)$commentID, $key, $single);
        if (($single && $value === '') || (!$single && $value === [])) {
            return null;
        }
        return $value;
    }

    /**
     * @return array<string,mixed>
     */
    public function getAllCommentMeta(string|int|object $commentObjectOrID): array
    {
        if (is_object($commentObjectOrID)) {
            /** @var WP_Comment */
            $comment = $commentObjectOrID;
            $commentID = $comment->comment_ID;
        } else {
            $commentID = $commentObjectOrID;
        }

        $meta = get_comment_meta((int)$commentID) ?? [];
        if (!is_array($meta)) {
            return [];
        }

        return array_map(
            /**
             * @param mixed[] $items
             * @return mixed[]
             */
            function (array $items): array {
                return array_map(
                    maybe_unserialize(...),
                    $items
                );
            },
            $meta
        );
    }

    /**
     * @return string[]
     */
    public function getCommentMetaKeys(string|int|object $commentObjectOrID): array
    {
        return array_keys($this->getAllCommentMeta($commentObjectOrID));
    }
}
