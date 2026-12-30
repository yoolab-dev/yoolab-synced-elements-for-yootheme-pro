<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\Dependents;
use SyncedElements\Guard;

/**
 * When a block is saved, trashed or restored, the pages showing it are stale in every page cache.
 * Cleans WordPress's own post cache for them, purges the page caches it knows, and announces the
 * change so other tools (static export, CDN purge) can follow:
 *
 *     do_action('syncel/block_changed', int $blockId, list<int> $postIds)
 *
 * Trashing or restoring also fires save_post, so changes are collected and handled once per block
 * at the end of the request.
 */
final class CachePurger
{
    /** @var array<int, true> blocks changed in this request */
    private array $changed = [];

    /** Hooked on save_post_syncel_block, trashed_post and untrashed_post. */
    public function changed(int $postId): void
    {
        // The post is stored already: a fault here must not look like a failed save.
        Guard::run('cache purge', fn() => $this->remember($postId));
    }

    private function remember(int $postId): void
    {
        if (get_post_type($postId) !== BlockPostType::TYPE || wp_is_post_revision($postId) !== false) {
            return;
        }

        if ($this->changed === []) {
            add_action('shutdown', [$this, 'flush']);
        }
        $this->changed[$postId] = true;
    }

    public function flush(): void
    {
        $blocks = array_keys($this->changed);
        $this->changed = [];

        foreach ($blocks as $blockId) {
            // Other plugins' code runs in here: what one of them breaks must not reach the other blocks, nor the response.
            Guard::run('cache purge', static fn() => self::announce($blockId));
        }
    }

    private static function announce(int $blockId): void
    {
        $ids = Dependents::of(
            $blockId,
            static fn(int $id): array => array_map(static fn(\WP_Post $p): int => $p->ID, UsageIndexer::posts($id)),
            static fn(int $id): bool => get_post_type($id) === BlockPostType::TYPE,
        );

        foreach ($ids as $id) {
            clean_post_cache($id);
            self::purge($id);
        }

        do_action('syncel/block_changed', $blockId, $ids);
    }

    /** Page caches with a documented per-post purge; each only when it is active. */
    private static function purge(int $id): void
    {
        if (has_action('litespeed_purge_post') !== false) {
            do_action('litespeed_purge_post', $id); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook
        }
        if (function_exists('rocket_clean_post')) {
            rocket_clean_post($id);
        }
        if (function_exists('w3tc_flush_post')) {
            w3tc_flush_post($id);
        }
        if (function_exists('wpsc_delete_post_cache')) {
            wpsc_delete_post_cache($id);
        }
    }
}
