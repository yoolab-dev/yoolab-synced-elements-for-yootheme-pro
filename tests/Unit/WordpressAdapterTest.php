<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/wp-doubles.php';

use SyncedElements\WordPress\CachePurger;
use SyncedElements\WordPress\UsageIndexer;
use SyncedElements\WordPress\WpBlockStore;

/**
 * A WordPress site for one test.
 *
 * @param array<string, mixed> $site
 */
function wordpressSite(array $site = []): void
{
    $GLOBALS['wp_site'] = $site + ['posts' => [], 'found' => [], 'meta' => [], 'writes' => [], 'asked' => [], 'options' => []];
    unset($GLOBALS['wpdb']);
}

function placing(int ...$blocks): string
{
    $children = array_map(static fn(int $block): array => ['type' => 'syncel_block', 'props' => ['block' => $block]], $blocks);

    return '<p>Rendered</p><!--more--><!-- ' . json_encode(['type' => 'layout', 'children' => $children]) . ' -->';
}

describe('the "Used in" index', function () {
    it('is filled once from every stored post that mentions the element', function () {
        wordpressSite();
        $GLOBALS['wpdb'] = $wpdb = new wpdb([
            (object) ['ID' => '21', 'post_content' => placing(8, 9)],
            (object) ['ID' => '22', 'post_content' => '<p>"type":"syncel_block"</p>'],
        ]);

        expect(UsageIndexer::backfill())->toBe(2);

        // The table is a placeholder too: WordPress quotes it, and the query text has no variable part.
        expect($wpdb->prepared)->toBe([[
            "SELECT ID, post_content FROM %i WHERE ID > %d AND post_content LIKE %s AND post_type <> 'revision' AND post_status <> 'trash' ORDER BY ID LIMIT %d",
            'wp_posts',
            0,
            '%"type":"syncel\_block"%',
            50,
        ]]);
        expect($GLOBALS['wp_site']['meta'])->toBe([21 => ['_syncel_uses' => [8, 9]]]);
        expect($GLOBALS['wp_site']['options'])->toBe(['syncel_indexed' => [1, false]]);
    });

    it('is filled 50 posts at a time, and WordPress forgets them after each round', function (int $posts, array $starts) {
        wordpressSite();
        $ids = range(101, 100 + $posts);
        $GLOBALS['wpdb'] = $wpdb = new wpdb(array_map(static fn(int $id): object => (object) ['ID' => (string) $id, 'post_content' => placing(8)], $ids));

        expect(UsageIndexer::backfill())->toBe($posts);

        expect(array_column($wpdb->prepared, 2))->toBe($starts); // each round starts after the last post of the one before
        expect(array_keys($GLOBALS['wp_site']['meta']))->toBe($ids);
        expect($GLOBALS['wp_site']['did'])->toBe(array_merge(...array_fill(0, count($starts), ['START TRANSACTION', 'COMMIT', 'let go'])));
        expect(array_sum(array_column($GLOBALS['wp_site']['primed'], 1)))->toBe($posts);
        expect(array_column($GLOBALS['wp_site']['writes'], 0))->toBe(array_fill(0, $posts, 'add')); // nothing to delete in a new index
    })->with([
        'less than one round' => [49, [0]],
        'exactly one round' => [50, [0, 150]],
        'more than two' => [120, [0, 150, 200]],
    ]);

    it('asks WordPress to forget only when its cache can do that', function () {
        wordpressSite(['cache' => false]);
        UsageIndexer::letGo();
        expect($GLOBALS['wp_site'])->not->toHaveKey('did');
    });

    it('is left alone when WordPress has no database object', function () {
        wordpressSite();
        expect(UsageIndexer::backfill())->toBe(0);
        expect($GLOBALS['wp_site']['options'])->toBe([]);
    });

    it('follows a save: the rows of a post are replaced when its blocks changed', function () {
        wordpressSite(['meta' => [21 => ['_syncel_uses' => ['8', '3']]]]);

        UsageIndexer::index(21, new WP_Post(21, post_content: placing(9, 8)));

        expect($GLOBALS['wp_site']['writes'])->toBe([['delete', 21, '_syncel_uses'], ['add', 21, '_syncel_uses', 8], ['add', 21, '_syncel_uses', 9]]);
    });

    it('writes nothing when the blocks of a post are the same as before', function () {
        wordpressSite(['meta' => [21 => ['_syncel_uses' => ['9', '8']]]]);

        UsageIndexer::index(21, new WP_Post(21, post_content: placing(8, 9)));

        expect($GLOBALS['wp_site']['writes'])->toBe([]);
    });

    it('writes nothing for what is no stored post', function (int $id, WP_Post $post) {
        wordpressSite(['autosaves' => [31]]);

        UsageIndexer::index($id, $post);

        expect($GLOBALS['wp_site']['writes'])->toBe([]);
    })->with([
        'a post without an id' => [0, new WP_Post(0, post_content: placing(8))],
        'a revision' => [30, new WP_Post(30, 'revision', post_content: placing(8))],
        'an autosave' => [31, new WP_Post(31, post_content: placing(8))],
    ]);

    it('names the newest posts that place a block, of every type that can, and counts them all', function () {
        [$page, $form] = [new WP_Post(21), new WP_Post(40, 'bfforms_form')];
        wordpressSite(['found' => [3 => $page, 7 => $form], 'total' => 5000]);

        expect(UsageIndexer::posts(8, 2))->toBe(['posts' => [$page, $form], 'total' => 5000]);
        expect($GLOBALS['wp_site']['asked'])->toBe([[
            'post_type' => ['post', 'page', 'syncel_block'],
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'meta_key' => '_syncel_uses',
            'meta_value' => '8',
            'posts_per_page' => 2,
            'ignore_sticky_posts' => true,
            'suppress_filters' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]]);
    });

    it('names no post when WordPress answers with something else', function (?array $found) {
        wordpressSite(['found' => $found, 'total' => 0]);
        expect(UsageIndexer::posts(8, 20))->toBe(['posts' => [], 'total' => 0]);
    })->with(['nothing' => [null], 'ids' => [[21, 22]]]);

    it('gives the ids of every post that places a block, and never their content', function () {
        wordpressSite(['found' => [3 => 21, 7 => '40']]);

        expect(UsageIndexer::ids(8))->toBe([21, 40]);
        expect($GLOBALS['wp_site']['asked'])->toBe([[
            'post_type' => ['post', 'page', 'syncel_block'],
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'meta_key' => '_syncel_uses',
            'meta_value' => '8',
            'numberposts' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]]);
    });
});

describe('a changed block', function () {
    it('cleans every page that shows it, also through another block, and says so once', function () {
        // Block 8 stands in page 21 and in block 9, and block 9 in page 22.
        wordpressSite([
            'posts' => [8 => new WP_Post(8, 'syncel_block', 'private')],
            'found' => static fn(array $args): array => isset($args['meta_value']) ? ['8' => [21, 9], '9' => [22]][$args['meta_value']] ?? [] : [8, 9],
            'hooks' => ['litespeed_purge_post' => []],
        ]);

        $purger = new CachePurger();
        $purger->changed(8);
        $purger->changed(8);
        expect($GLOBALS['wp_site']['hooks']['shutdown'])->toHaveCount(1);
        ($GLOBALS['wp_site']['hooks']['shutdown'][0])();

        expect($GLOBALS['wp_site']['did'])->toBe([
            'clean 21', ['litespeed_purge_post', 21], 'clean 9', ['litespeed_purge_post', 9], 'clean 22', ['litespeed_purge_post', 22],
            'let go',
            ['syncel/block_changed', 8, [21, 9, 22]],
        ]);
        expect(array_unique(array_column($GLOBALS['wp_site']['asked'], 'fields')))->toBe(['ids']); // no question loads a page
        expect($GLOBALS['wp_site']['asked'])->toHaveCount(3); // the blocks once, then the pages of block 8 and of block 9
    });

    it('lets go of the pages after every hundred', function (int $pages, int $rounds) {
        wordpressSite([
            'posts' => [8 => new WP_Post(8, 'syncel_block', 'private')],
            'found' => static fn(array $args): array => isset($args['meta_value']) ? ($pages > 0 ? range(101, 100 + $pages) : []) : [8],
        ]);
        $purger = new CachePurger();
        $purger->changed(8);
        $purger->flush();

        expect(array_count_values(array_filter($GLOBALS['wp_site']['did'], is_string(...)))['let go'] ?? 0)->toBe($rounds);
        expect($GLOBALS['wp_site']['did'][array_key_last($GLOBALS['wp_site']['did'])][2])->toHaveCount($pages);
    })->with(['none' => [0, 0], 'a hundred' => [100, 1], 'one more' => [101, 2]]);

    it('is ignored when it is no block', function () {
        wordpressSite(['posts' => [21 => new WP_Post(21)]]);
        (new CachePurger())->changed(21);
        expect($GLOBALS['wp_site'])->not->toHaveKey('hooks');
    });
});

describe('blocks on WordPress', function () {
    it('give their layout only as a block that is private or published', function (string $type, string $status, ?string $layout) {
        wordpressSite(['posts' => [8 => new WP_Post(8, $type, $status, '<!-- {"type":"layout"} -->')]]);
        expect((new WpBlockStore())->layout(8))->toBe($layout);
    })->with([
        'a private block, the normal state' => ['syncel_block', 'private', '{"type":"layout"}'],
        'a published block' => ['syncel_block', 'publish', '{"type":"layout"}'],
        'a draft block' => ['syncel_block', 'draft', null],
        'a trashed block' => ['syncel_block', 'trash', null],
        'a private page of the site' => ['page', 'private', null],
        'a published post of the site' => ['post', 'publish', null],
    ]);

    it('give nothing for an id that is no post', function (int $id) {
        wordpressSite(['posts' => [8 => new WP_Post(8, 'syncel_block', 'private', '<!-- {"type":"layout"} -->')]]);
        $store = new WpBlockStore();
        expect($store->layout($id))->toBeNull()->and($store->find($id))->toBeNull();
    })->with([0, -8, 9]);

    it('are listed for the builder and for the library screen, as lists', function () {
        [$footer, $header] = [new WP_Post(8, 'syncel_block', 'private', post_title: 'Footer'), new WP_Post(9, 'syncel_block', 'publish', post_title: 'Header')];
        wordpressSite(['found' => [4 => $footer, 6 => $header]]);
        $store = new WpBlockStore();

        expect($store->all())->toBe([['id' => 8, 'title' => 'Footer'], ['id' => 9, 'title' => 'Header']]);
        expect($store->posts())->toBe([$footer, $header]);
        expect(array_column($GLOBALS['wp_site']['asked'], 'post_status'))->toBe([['private', 'publish'], ['private', 'publish', 'draft', 'pending', 'future']]);
    });

    it('open in the builder, and closing goes back to the builder of the page that shows them', function () {
        wordpressSite(['posts' => [8 => new WP_Post(8, 'syncel_block', 'private')], 'queried' => 21]);
        $back = 'customizer?' . http_build_query(['site' => 'https://site.example/?p=21', 'section' => 'builder']);

        expect((new WpBlockStore())->editUrl(8))->toBe('customizer?' . http_build_query(['site' => 'https://site.example/?p=8', 'section' => 'builder', 'return' => $back]));
        expect((new WpBlockStore())->editUrl(8, '/wp-admin/themes.php?page=syncel'))
            ->toBe('customizer?' . http_build_query(['site' => 'https://site.example/?p=8', 'section' => 'builder', 'return' => '/wp-admin/themes.php?page=syncel']));
    });

    it('have no builder address when WordPress refuses', function (array $site) {
        wordpressSite($site);
        expect((new WpBlockStore())->editUrl(8))->toBeNull();
    })->with([
        'no such post' => [[]],
        'a page of the site' => [['posts' => [8 => new WP_Post(8, 'page', 'private')]]],
        'a trashed block' => [['posts' => [8 => new WP_Post(8, 'syncel_block', 'trash')]]],
        'a user who may not edit it' => [['posts' => [8 => new WP_Post(8, 'syncel_block', 'private')], 'can' => false]],
        'a block without an address' => [['posts' => [8 => new WP_Post(8, 'syncel_block', 'private')], 'links' => [8 => false]]],
    ]);
});
