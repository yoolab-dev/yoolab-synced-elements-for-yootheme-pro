<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\Guard;

/**
 * Blocks on WordPress: one private post of type `syncel_block` per block. Its `post_content`
 * holds the builder layout like a page (`<!-- {json} -->`), so the YOOtheme builder edits it like a
 * page, and YOOtheme's save (wp_update_post) creates revisions.
 */
final class BlockPostType
{
    public const TYPE = 'syncel_block';

    /** Statuses a block renders in; drafts, pending and trashed blocks count as missing. */
    public const STATUSES = ['private', 'publish'];

    /** Registered on `init`: never in menus, search, REST, feeds or sitemaps. */
    public static function register(): void
    {
        Guard::run('post type', self::add(...));
    }

    private static function add(): void
    {
        register_post_type(self::TYPE, [
            'label' => 'Synced Elements',
            'public' => false,
            // The customizer previews the block at its own URL (singular query). Blocks are
            // private, so visitors get a 404 there.
            'publicly_queryable' => true,
            'exclude_from_search' => true,
            'show_ui' => false,
            'show_in_nav_menus' => false,
            'show_in_rest' => false,
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => 'syncel_block',
            'capability_type' => 'page',
            'map_meta_cap' => true,
            'supports' => ['title', 'editor', 'revisions'],
        ]);
    }

    /**
     * Hooked on `wp_untrash_post_status`. WordPress restores trashed posts as drafts (since 5.6),
     * and a draft block renders nothing: every page using it would go blank. Restore the status it
     * had before the trash instead.
     */
    public static function untrashStatus(string $newStatus, int $postId, string $previousStatus): string
    {
        return Guard::run('restored status', static fn(): string => get_post_type($postId) === self::TYPE && in_array($previousStatus, self::STATUSES, true)
            ? $previousStatus
            : $newStatus, $newStatus);
    }

    /** Whether a post may be rendered as a block: our type only, usable statuses only. */
    public static function accepts(string $type, string $status): bool
    {
        return $type === self::TYPE && in_array($status, self::STATUSES, true);
    }
}
