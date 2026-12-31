<?php

declare(strict_types=1);

use SyncedElements\SectionUnwrap;

function wrapper(array $props, array $instanceChildren, array $columnExtra = []): object
{
    $instance = (object) ['type' => 'syncel_block', 'props' => ['block' => 7], 'attrs' => ['id' => 'x'], 'children' => $instanceChildren];

    return (object) ['type' => 'section', 'props' => $props, 'children' => [
        (object) ['type' => 'row', 'children' => [(object) ['type' => 'column', 'children' => [$instance, ...$columnExtra]]]],
    ]];
}

function section(string $text): object
{
    return (object) ['type' => 'section', 'props' => ['style' => 'muted'], 'children' => [(object) ['type' => 'text', 'props' => ['content' => $text]]]];
}

it('turns a marked wrapper into the instance holding the block sections', function () {
    $node = wrapper([SectionUnwrap::MARK => true], [section('A'), section('B')]);
    SectionUnwrap::apply($node);

    expect($node->type)->toBe('syncel_block')
        ->and($node->props)->toBe(['block' => 7])
        ->and($node->attrs)->toBe(['id' => 'x'])
        ->and($node->children)->toHaveCount(2)
        ->and($node->children[0]->props['style'])->toBe('muted');
});

it('keeps the nesting when it should', function (object $node) {
    SectionUnwrap::apply($node);

    expect($node->type)->toBe('section');
})->with([
    'unmarked section' => fn() => wrapper([], [section('A')]),
    'missing block' => fn() => wrapper([SectionUnwrap::MARK => true], []),
    'block is an element' => fn() => wrapper([SectionUnwrap::MARK => true], [(object) ['type' => 'headline']]),
    'instance next to other content' => fn() => wrapper([SectionUnwrap::MARK => true], [section('A')], [(object) ['type' => 'text']]),
]);

it('leaves a block alone while it is edited in its own builder', function () {
    $layout = SyncedElements\Library::toLayout((object) ['type' => 'headline']);
    $section = $layout->children[0];
    SectionUnwrap::apply($section);

    expect($section->type)->toBe('section')
        ->and($section->children[0]->children[0]->children[0]->type)->toBe('headline');
});

it('leaves nothing of the wrapper behind', function () {
    $node = wrapper([SectionUnwrap::MARK => true], [section('A')]);
    $node->name = 'Wrapper';
    $node->source = (object) ['query' => 'posts'];
    SectionUnwrap::apply($node);

    expect(array_keys(get_object_vars($node)))->toBe(['type', 'props', 'attrs', 'children']);
});
