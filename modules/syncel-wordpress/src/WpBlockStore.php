<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\BlockStore;
use SyncedElements\LayoutJson;

final class WpBlockStore implements BlockStore
{
    public function layout(int $id): ?string
    {
        $post = $id > 0 ? get_post($id) : null;

        // Any other post type is refused: an instance must never pull a private page, a draft or
        // another plugin's content into a public page.
        if (!$post instanceof \WP_Post || !BlockPostType::accepts($post->post_type, $post->post_status)) {
            return null;
        }

        return LayoutJson::fromContent($post->post_content);
    }
}
