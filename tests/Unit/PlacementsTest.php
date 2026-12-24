<?php

declare(strict_types=1);

use SyncedElements\Joomla\Placements;

$layout = '{"type":"layout","children":[{"type":"section","children":[{"type":"syncel_block","props":{"block":7}},{"type":"syncel_block","props":{"block":3}}]}]}';

test('an article keeps its layout in a comment', function () use ($layout) {
    expect(Placements::blocks('article', "<!-- {$layout} -->"))->toBe([3, 7])
        ->and(Placements::blocks('article', $layout))->toBe([]);
});

test('a builder module stores its layout as plain JSON', function () use ($layout) {
    expect(Placements::blocks('module', $layout))->toBe([3, 7])
        ->and(Placements::blocks('module', ''))->toBe([])
        ->and(Placements::blocks('module', '<p>"type":"syncel_block"</p>'))->toBe([]);
});
