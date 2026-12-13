<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\BlockStore;
use SyncedElements\LayoutJson;
use YOOtheme\Url;

final class WpBlockStore implements BlockStore
{
    public function layout(int $id): ?string
    {
        $post = $this->find($id);

        // Any other post type is refused: an instance must never pull a private page, a draft or
        // another plugin's content into a public page.
        if ($post === null || !BlockPostType::accepts($post->post_type, $post->post_status)) {
            return null;
        }

        return LayoutJson::fromContent($post->post_content);
    }

    public function all(): array
    {
        $posts = get_posts([
            'post_type' => BlockPostType::TYPE,
            'post_status' => BlockPostType::STATUSES,
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'suppress_filters' => true,
        ]);

        return array_map(static fn(\WP_Post $post): array => ['id' => $post->ID, 'title' => $post->post_title], $posts);
    }

    public function editUrl(int $id): ?string
    {
        $post = $this->find($id);

        // Drafts stay editable (that is how they get published); trashed blocks do not.
        if ($post === null || $post->post_type !== BlockPostType::TYPE || $post->post_status === 'trash'
            || !current_user_can('edit_post', $post->ID)) {
            return null;
        }

        $site = get_permalink($post);
        if ($site === false) {
            return null;
        }

        $params = ['site' => $site, 'section' => 'builder'];
        // The customizer's close button goes to `return` (validated by YOOtheme with
        // wp_validate_redirect): back to the builder of the page that placed the block.
        if (is_singular() && ($current = get_queried_object_id()) > 0 && $current !== $post->ID
            && ($page = get_permalink($current)) !== false) {
            $params['return'] = Url::route('customizer', ['site' => $page, 'section' => 'builder']);
        }

        return Url::route('customizer', $params);
    }

    private function find(int $id): ?\WP_Post
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post ? $post : null;
    }
}
