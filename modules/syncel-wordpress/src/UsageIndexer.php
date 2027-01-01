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

    /** Posts read at a time where all of them have to be read. */
    private const BATCH = 50;

    /** Hooked on `save_post` (YOOtheme's builder saves through wp_update_post). The post is stored already: a fault costs the index only. */
    public static function onSave(int $postId, \WP_Post $post): void
    {
        Guard::run('index', static fn() => self::index($postId, $post));
    }

    public static function index(int $postId, \WP_Post $post): void
    {
        if ($post->post_type === 'revision' || wp_is_post_autosave($postId) !== false) {
            return;
        }

        self::store($postId, $post->post_content);
    }

    private static function store(int $postId, string $content): void
    {
        if ($postId < 1) {
            return;
        }

        $ids = UsageIndex::fromContent($content);
        $current = array_map(Typed::int(...), (array) get_post_meta($postId, self::META, false));
        sort($current);

        if ($current === $ids) {
            return;
        }

        if ($current !== []) {
            delete_post_meta($postId, self::META);
        }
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
        $count = 0;
        $last = 0;
        do {
            // Trashed and revision rows are skipped (revisions are not placements).
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off backfill, no API searches post_content
            $rows = array_map(Typed::map(...), (array) $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_content FROM %i WHERE ID > %d AND post_content LIKE %s AND post_type <> 'revision' AND post_status <> 'trash' ORDER BY ID LIMIT %d",
                $wpdb->posts,
                $last,
                $like,
                self::BATCH,
            )));
            update_meta_cache('post', array_map(Typed::int(...), array_column($rows, 'ID'))); // one question for all of them
            // One write to the disk for the whole round: one for every row takes a large site past PHP's 30 seconds.
            $wpdb->query('START TRANSACTION'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no API for it
            try {
                foreach ($rows as $row) {
                    $last = Typed::int($row['ID'] ?? 0);
                    self::store($last, Typed::string($row['post_content'] ?? ''));
                    $count++;
                }
            } finally {
                $wpdb->query('COMMIT'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- same
            }
            self::letGo();
        } while (count($rows) === self::BATCH);

        update_option(self::INDEXED, 1, false);

        return $count;
    }

    /** @return list<int> ids of the posts (any type, not trashed) that place the block: all of them, without their content */
    public static function ids(int $blockId): array
    {
        return array_values(array_map(Typed::int(...), get_posts([...self::placing($blockId), 'numberposts' => -1, 'fields' => 'ids', 'no_found_rows' => true])));
    }

    /**
     * The newest posts that place the block, and how many there are.
     *
     * @return array{posts: list<\WP_Post>, total: int}
     */
    public static function posts(int $blockId, int $limit): array
    {
        $query = new \WP_Query([
            ...self::placing($blockId),
            'posts_per_page' => $limit,
            'ignore_sticky_posts' => true,
            'suppress_filters' => true, // as in get_posts(): a multilingual plugin would leave out the other languages
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $posts = array_values(array_filter($query->posts ?? [], static fn(mixed $post): bool => $post instanceof \WP_Post));

        return ['posts' => $posts, 'total' => max(count($posts), $query->found_posts)];
    }

    /**
     * WordPress keeps every post it reads in memory until the request ends, its content included. Whoever walks through all pages
     * calls this now and then. Only the copy in memory goes: a cache on a server (Redis, Memcached) keeps its entries.
     */
    public static function letGo(): void
    {
        if (wp_cache_supports('flush_runtime')) {
            wp_cache_flush_runtime();
        }
    }

    /** @return array{post_type: list<string>, post_status: list<string>, meta_key: string, meta_value: string} */
    private static function placing(int $blockId): array
    {
        return [
            // Not 'any': it skips types excluded from search, such as blocks inside other blocks
            // or Bridged Forms definitions.
            'post_type' => array_values(array_diff(get_post_types(), ['revision', 'nav_menu_item', 'attachment'])),
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the "Used in" index; admin screen and cache purge only
            'meta_value' => (string) $blockId, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same
        ];
    }
}
