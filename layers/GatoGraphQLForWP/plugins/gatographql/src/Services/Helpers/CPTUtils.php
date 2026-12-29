<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\Helpers;

use WP_Post;

use function wp_strip_all_tags;

class CPTUtils
{
    /**
     * Get the description of the post, defined in the excerpt
     */
    public function getCustomPostDescription(WP_Post $post): string
    {
        return wp_strip_all_tags($post->post_excerpt);
    }
}
