<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\Helpers;

use GatoGraphQL\GatoGraphQL\Services\Blocks\BlockInterface;
use WP_Post;

use function parse_blocks;
use function is_object;
use function get_post;
use function array_values;
use function array_filter;
use function count;

class BlockHelpers
{
    /**
     * After parsing a post, cache its blocks
     *
     * @var array<int,array<mixed>>
     */
    protected array $blockCache = [];

    /**
     * Extract the blocks from the post
     *
     * @return array<string,mixed> The block stores its data as property => value
     */
    public function getBlocksFromCustomPost(
        WP_Post|int $configurationPostOrID
    ): array {
        if (is_object($configurationPostOrID)) {
            $configurationPost = $configurationPostOrID;
            $configurationPostID = $configurationPost->ID;
        } else {
            $configurationPostID = $configurationPostOrID;
            $configurationPost = get_post($configurationPostID);
        }
        /**
         * If there's either no post or ID, then that object
         * doesn't exist (or maybe it's draft or trashed)
         */
        if ($configurationPost === null || !$configurationPostID) {
            return [];
        }
        // If it's trashed, then do not use
        if ($configurationPost->post_status === 'trash') {
            return [];
        }

        // Get the blocks from the inner cache, if available
        if (isset($this->blockCache[$configurationPostID])) {
            $blocks = $this->blockCache[$configurationPostID];
        } else {
            $blocks = parse_blocks($configurationPost->post_content);
            $this->blockCache[$configurationPostID] = $blocks;
        }

        return $blocks;
    }

    /**
     * Read the configuration post, and extract the configuration, contained through the specified block
     *
     * @return array<array<string,mixed>> A list of block data, each as an array
     */
    public function getBlocksOfTypeFromCustomPost(
        WP_Post|int $configurationPostOrID,
        BlockInterface $block
    ): array {
        $blocks = $this->getBlocksFromCustomPost($configurationPostOrID);

        // Obtain the blocks for the provided block type
        $blockFullName = $block->getBlockFullName();
        return array_values(array_filter(
            $blocks,
            fn ($block) => $block['blockName'] === $blockFullName
        ));
    }

    /**
     * Read the single block of a certain type, contained in the post.
     * If there are more than 1, or none, return null
     *
     * @return array<string,mixed>|null Data inside the block is saved as key (string) => value
     */
    public function getSingleBlockOfTypeFromCustomPost(
        WP_Post|int $configurationPostOrID,
        BlockInterface $block
    ): ?array {
        $blocks = $this->getBlocksOfTypeFromCustomPost($configurationPostOrID, $block);
        if (count($blocks) !== 1) {
            return null;
        }
        return $blocks[0];
    }
}
