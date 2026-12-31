<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\Typed;
use SyncedElements\Guard;
use SyncedElements\Resolver;
use SyncedElements\UsageIndex;

/**
 * "Used in": which posts, builder templates and library entries place each block.
 *
 * Posts are indexed when they are saved (one `_syncel_uses` meta row per placed block), so a meta
 * query finds the posts using a block. Templates and library entries live in YOOtheme's storage
 * and are few, so they are read when the list is shown.
 */
final class UsageIndexer
{
    public const META = '_syncel_uses';

    /** Option set once every post saved before the plugin was active has been indexed. */
    public const INDEXED = 'syncel_indexed';

    /** Hooked on `save_post` (YOOtheme's builder saves through wp_update_post). The post is stored already: a fault costs the index only. */
    public static function onSave(int $postId, \WP_Post $post): void
    {
        Guard::run('index', static fn() => self::index($postId, $post));
    }

    public static function index(int $postId, \WP_Post $post): void
    {
        if ($postId < 1 || $post->post_type === 'revision' || wp_is_post_autosave($postId) !== false) {
            return;
        }

        $ids = UsageIndex::fromContent($post->post_content);
        $current = array_map(Typed::int(...), (array) get_post_meta($postId, self::META, false));
        sort($current);

        if ($current === $ids) {
            return;
        }

        delete_post_meta($postId, self::META);
        foreach ($ids as $id) {
            add_post_meta($postId, self::META, $id);
        }
    }

    /** Indexes every post whose content mentions the element; returns how many were indexed. */
    public static function backfill(): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!$wpdb instanceof \wpdb) {
            return 0;
        }

        $like = '%' . $wpdb->esc_like('"type":"' . Resolver::TYPE . '"') . '%';
        // Ids only; trashed and revision rows are skipped (revisions are not placements).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off backfill, no API searches post_content
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM %i WHERE post_content LIKE %s AND post_type <> 'revision' AND post_status <> 'trash'",
            $wpdb->posts,
            $like,
        ));

        $count = 0;
        foreach ($ids as $id) {
            $post = get_post((int) $id);
            if ($post instanceof \WP_Post) {
                self::index($post->ID, $post);
                $count++;
            }
        }

        update_option(self::INDEXED, 1, false);

        return $count;
    }

    /** @return list<\WP_Post> posts (any type, not trashed) that place the block */
    public static function posts(int $blockId): array
    {
        return array_values(get_posts([
            // Not 'any': it skips types excluded from search, such as blocks inside other blocks
            // or Bridged Forms definitions.
            'post_type' => array_values(array_diff(get_post_types(), ['revision', 'nav_menu_item', 'attachment'])),
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'numberposts' => -1,
            'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the "Used in" index; admin screen and cache purge only
            'meta_value' => (string) $blockId, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same
            'no_found_rows' => true,
            'update_post_term_cache' => false,
        ]));
    }
}
