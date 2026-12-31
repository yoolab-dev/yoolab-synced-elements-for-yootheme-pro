<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/wp-doubles.php';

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
        $home = new WP_Post(21, post_content: placing(8, 9));
        $plain = new WP_Post(22, post_content: '<p>"type":"syncel_block"</p>');
        wordpressSite(['posts' => [21 => $home, 22 => $plain]]);
        $GLOBALS['wpdb'] = $wpdb = new wpdb(['21', '22', '99']); // 99: deleted since the query

        expect(UsageIndexer::backfill())->toBe(2);

        // The table is a placeholder too: WordPress quotes it, and the query text has no variable part.
        expect($wpdb->prepared)->toBe([[
            "SELECT ID FROM %i WHERE post_content LIKE %s AND post_type <> 'revision' AND post_status <> 'trash'",
            'wp_posts',
            '%"type":"syncel\_block"%',
        ]]);
        expect($GLOBALS['wp_site']['meta'])->toBe([21 => ['_syncel_uses' => [8, 9]]]);
        expect($GLOBALS['wp_site']['options'])->toBe(['syncel_indexed' => [1, false]]);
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

    it('lists the posts that place a block, of every type that can', function () {
        [$page, $form] = [new WP_Post(21), new WP_Post(40, 'bfforms_form')];
        wordpressSite(['found' => [3 => $page, 7 => $form]]);

        expect(UsageIndexer::posts(8))->toBe([$page, $form]);
        expect($GLOBALS['wp_site']['asked'][0])->toMatchArray([
            'post_type' => ['post', 'page', 'syncel_block'],
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'meta_key' => '_syncel_uses',
            'meta_value' => '8',
        ]);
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
