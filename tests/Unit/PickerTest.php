<?php

declare(strict_types=1);

use SyncedElements\Picker;

it('lists blocks by title with their id, after an empty choice', function () {
    expect(Picker::options([['id' => 4, 'title' => 'Footer CTA'], ['id' => 9, 'title' => 'Footer CTA'], ['id' => 2, 'title' => '  ']]))
        ->toBe(['Pick a synced element' => '', 'Footer CTA (#4)' => 4, 'Footer CTA (#9)' => 9, 'Untitled (#2)' => 2]);
});

it('offers only the empty choice when there are no blocks', function () {
    expect(Picker::options([]))->toBe(['Pick a synced element' => '']);
});

it('shows a title without the spaces around it', function () {
    expect(Picker::options([['id' => 1, 'title' => "  Footer CTA\t"]]))->toBe(['Pick a synced element' => '', 'Footer CTA (#1)' => 1]);
});
