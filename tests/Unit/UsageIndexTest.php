<?php

declare(strict_types=1);

use SyncedElements\LayoutJson;
use SyncedElements\UsageIndex;

it('collects every placed block once, in order, at any depth', function () {
    $layout = json_decode('{"type":"layout","children":[
        {"type":"section","children":[{"type":"row","children":[{"type":"column","children":[
            {"type":"syncel_block","props":{"block":12}},
            {"type":"syncel_block","props":{"block":"3"}},
            {"type":"fragment","children":[{"type":"syncel_block","props":{"block":12}}]}
        ]}]}]},
        {"type":"syncel_block","props":{"block":0}},
        {"type":"syncel_block","props":{}},
        {"type":"headline","props":{"block":44}}
    ]}');

    expect(UsageIndex::collect($layout))->toBe([3, 12]);
});

it('reads the layout from stored content', function () {
    $content = '<!-- {"type":"layout","children":[{"type":"syncel_block","props":{"block":8}}]} --><p>Rendered</p>';

    expect(UsageIndex::fromContent($content))->toBe([8])
        ->and(UsageIndex::fromContent('<p>Classic content</p>'))->toBe([])
        ->and(UsageIndex::fromContent('<!-- {broken -->'))->toBe([])
        ->and(UsageIndex::collect((object) []))->toBe([]);
});

it('reads the layout where YOOtheme stores it on WordPress and Joomla', function () {
    // WordPress, as saved by the builder (seen on YOOtheme Pro 5.0.56): rendered HTML first.
    $wordpress = "<div class=\"uk-section\"><p>SYNCEL</p></div>\n<!--more-->\n<!-- {\"type\":\"layout\",\"version\":\"5.0.56\"} -->";

    expect(LayoutJson::fromContent($wordpress))->toBe('{"type":"layout","version":"5.0.56"}')
        ->and(LayoutJson::fromContent('<!-- {"type":"layout"} -->'))->toBe('{"type":"layout"}')
        ->and(LayoutJson::fromContent('<p>No layout</p><!-- plain comment -->'))->toBeNull()
        ->and(UsageIndex::fromContent("<p>x</p>\n<!--more-->\n<!-- {\"type\":\"layout\",\"children\":[{\"type\":\"syncel_block\",\"props\":{\"block\":5}}]} -->"))->toBe([5]);
});

it('finds blocks placed in builder templates and library entries', function () {
    $templates = [
        't1' => ['name' => 'Single post', 'type' => 'single-post', 'layout' => ['type' => 'layout', 'children' => [
            ['type' => 'section', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => [
                ['type' => 'syncel_block', 'props' => ['block' => 7]],
            ]]]]]],
        ]]],
        't2' => ['name' => 'Archive', 'layout' => ['type' => 'layout', 'children' => []]],
    ];
    $library = [
        'lib1' => ['type' => 'syncel_block', 'name' => 'Footer preset', 'props' => ['block' => 7]],
        'lib2' => ['type' => 'section', 'name' => 'Promo', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => [
            ['type' => 'syncel_block', 'props' => ['block' => 9]],
        ]]]]]],
    ];

    expect(UsageIndex::inStorage($templates, $library))->toBe([
        7 => ['Template: Single post', 'Library: Footer preset'],
        9 => ['Library: Promo'],
    ])->and(UsageIndex::inStorage(null, null))->toBe([]);
});

// --- Found by the mutation run: the suite let these wrong answers through.

it('collects the synced element with the number 1', function () {
    expect(UsageIndex::collect((object) ['type' => 'layout', 'children' => [(object) ['type' => 'syncel_block', 'props' => ['block' => 1]]]]))->toBe([1]);
});

it('reads a template that is an object as well, and skips what is not a template', function () {
    // YOOtheme's storage hands out arrays (json_decode with true); an object is what a caller with decoded JSON has.
    $placed = ['type' => 'layout', 'children' => [['type' => 'syncel_block', 'props' => ['block' => 7]]]];
    $templates = ['t1' => (object) ['name' => 'Single post', 'layout' => $placed], 't2' => ['layout' => $placed], 't3' => 'broken', 't4' => ['name' => 'No layout']];

    expect(UsageIndex::inStorage($templates, null))->toBe([7 => ['Template: Single post', 'Template: Untitled']])
        ->and(UsageIndex::inStorage('broken', 'broken'))->toBe([]);
});
