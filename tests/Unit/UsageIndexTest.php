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

it('only takes a layout comment at the start of the content', function () {
    expect(LayoutJson::fromContent("\n<!-- {\"type\":\"layout\"} -->"))->toBe('{"type":"layout"}')
        ->and(LayoutJson::fromContent('<p>x</p><!-- {"type":"layout"} -->'))->toBeNull();
});
