<?php

declare(strict_types=1);

use SyncedElements\Convert;
use SyncedElements\SectionUnwrap;

it('wraps an element in a marked section, a row and a column under a layout', function () {
    $layout = Convert::layout(['type' => 'headline', 'props' => ['content' => 'Hi']]);

    expect($layout->type)->toBe('layout')
        ->and($layout->children[0]->type)->toBe('section')
        ->and($layout->children[0]->props->{SectionUnwrap::MARK})->toBeTrue()
        ->and($layout->children[0]->children[0]->children[0]->children[0]->props->content)->toBe('Hi');
});

it('keeps a section as the only child of the layout', function () {
    $layout = Convert::layout(['type' => 'section', 'children' => [['type' => 'row']]]);

    expect($layout->type)->toBe('layout')
        ->and($layout->children)->toHaveCount(1)
        ->and($layout->children[0]->type)->toBe('section')
        ->and($layout->children[0]->children[0]->type)->toBe('row');
});

it('refuses what cannot become a block', function (mixed $node) {
    expect(Convert::layout($node))->toBeNull();
})->with([
    'not a node' => ['headline'],
    'null' => [null],
    'empty array' => [[]],
    'list' => [[['type' => 'headline']]],
    'no type' => [['props' => ['content' => 'x']]],
    'type not a string' => [['type' => ['headline']]],
    'type not an identifier' => [['type' => '<script>']],
    'upper case type' => [['type' => 'Headline']],
    'the page itself' => [['type' => 'layout', 'children' => []]],
    'already an instance' => [['type' => 'syncel_block', 'props' => ['block' => 3]]],
]);

it('refuses a node larger than the limit', function () {
    $node = ['type' => 'html', 'props' => ['content' => str_repeat('x', Convert::MAX_BYTES)]];

    expect(Convert::layout($node))->toBeNull();
});

it('leaves the caller data unchanged', function () {
    $node = (object) ['type' => 'headline', 'name' => 'Preset'];
    Convert::layout($node);

    expect($node)->toEqual((object) ['type' => 'headline', 'name' => 'Preset']);
});

it('normalises the title', function (mixed $in, string $out) {
    expect(Convert::title($in))->toBe($out);
})->with([
    'kept' => ['Footer CTA', 'Footer CTA'],
    'trimmed' => ['  Footer   CTA ', 'Footer CTA'],
    'empty' => ['', Convert::DEFAULT_TITLE],
    'spaces only' => ['   ', Convert::DEFAULT_TITLE],
    'not a string' => [['x'], Convert::DEFAULT_TITLE],
    'null' => [null, Convert::DEFAULT_TITLE],
]);

it('cuts a long title by characters, not bytes', function () {
    $title = Convert::title(str_repeat('é', Convert::MAX_TITLE + 10));

    expect(mb_strlen($title))->toBe(Convert::MAX_TITLE)
        ->and(mb_check_encoding($title, 'UTF-8'))->toBeTrue();
});
