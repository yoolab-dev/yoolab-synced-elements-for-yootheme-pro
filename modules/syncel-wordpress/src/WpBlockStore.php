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
        ]);

        return array_values(array_map(static fn(\WP_Post $post): array => ['id' => $post->ID, 'title' => $post->post_title], $posts));
    }

    public function editUrl(int $id, string $return = ''): ?string
    {
        $post = $this->find($id);

        // Drafts stay editable (that is how they get published); trashed blocks do not.
        if ($post === null || $post->post_type !== BlockPostType::TYPE || $post->post_status === 'trash'
            || !current_user_can('edit_post', $post->ID)) {
            return null;
        }

        $site = get_permalink($post->ID);
        if ($site === false) {
            return null;
        }

        $params = ['site' => $site, 'section' => 'builder'];
        // The customizer's close button goes to `return` (validated by YOOtheme with
        // wp_validate_redirect): by default back to the builder of the page that placed the block.
        if ($return === '' && is_singular() && ($current = get_queried_object_id()) > 0 && $current !== $post->ID
            && ($page = get_permalink($current)) !== false) {
            $return = Url::route('customizer', ['site' => $page, 'section' => 'builder']);
        }
        if ($return !== '') {
            $params['return'] = $return;
        }

        return Url::route('customizer', $params);
    }

    /** Creates a private block holding a layout; returns its id, or 0 on failure. */
    public function create(string $title, object $layout): int
    {
        $json = wp_json_encode($layout);
        if ($json === false) {
            return 0;
        }

        $id = wp_insert_post([
            'post_type' => BlockPostType::TYPE,
            'post_status' => 'private',
            'post_title' => $title,
            // wp_insert_post unslashes; slash so backslashes in the JSON survive.
            'post_content' => wp_slash('<!-- ' . $json . ' -->'),
        ], true);

        return is_int($id) ? $id : 0;
    }

    /** Copy of a block (title + " (copy)"), private; 0 when the source is not a block. */
    public function duplicate(int $id): int
    {
        $post = $this->find($id);
        if ($post === null || $post->post_type !== BlockPostType::TYPE || $post->post_status === 'trash'
            || !current_user_can('edit_post', $post->ID)) {
            return 0;
        }

        $copy = wp_insert_post([
            'post_type' => BlockPostType::TYPE,
            'post_status' => 'private',
            'post_title' => sprintf(/* translators: %s: name of the synced element that was duplicated */ __('%s (copy)', 'yoolab-synced-elements-for-yootheme-pro'), $post->post_title),
            'post_content' => wp_slash($post->post_content),
        ], true);

        return is_int($copy) ? $copy : 0;
    }

    /** @return list<\WP_Post> every block that is not trashed, by title */
    public function posts(): array
    {
        return array_values(get_posts([
            'post_type' => BlockPostType::TYPE,
            'post_status' => ['private', 'publish', 'draft', 'pending', 'future'],
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
            'update_post_term_cache' => false,
        ]));
    }

    public function find(int $id): ?\WP_Post
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post ? $post : null;
    }
}
