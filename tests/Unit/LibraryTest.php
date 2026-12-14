<?php

declare(strict_types=1);

use SyncedElements\Library;

$library = [
    'abc' => ['type' => 'layout', 'name' => 'Landing hero', 'children' => [['type' => 'section', 'children' => []]]],
    'def' => ['type' => 'button', 'name' => ' Big button ', 'props' => ['content' => 'Go']],
    'ghi' => ['type' => 'section', 'children' => []],
    'bad' => 'not a node',
];

it('lists library entries by name, falling back to the type', function () use ($library) {
    expect(Library::entries($library))->toBe([
        ['id' => 'def', 'name' => 'Big button', 'type' => 'button'],
        ['id' => 'abc', 'name' => 'Landing hero', 'type' => 'layout'],
        ['id' => 'ghi', 'name' => 'section', 'type' => 'section'],
    ])->and(Library::entries(null))->toBe([]);
});

it('keeps a saved layout as the root, without its library name', function () use ($library) {
    $layout = Library::toLayout($library['abc']);

    expect($layout->type)->toBe('layout')
        ->and($layout)->not->toHaveProperty('name')
        ->and($layout->children[0]->type)->toBe('section');
});

it('wraps a preset element in layout, section, row and column', function () use ($library) {
    $layout = Library::toLayout($library['def']);

    expect($layout->type)->toBe('layout')
        ->and($layout->children[0]->type)->toBe('section')
        ->and($layout->children[0]->children[0]->type)->toBe('row')
        ->and($layout->children[0]->children[0]->children[0]->type)->toBe('column')
        ->and($layout->children[0]->children[0]->children[0]->children[0]->props->content)->toBe('Go');
});

it('wraps a section only in a layout, and refuses what is not a node', function () use ($library) {
    $layout = Library::toLayout($library['ghi']);

    expect($layout->type)->toBe('layout')
        ->and($layout->children[0]->type)->toBe('section')
        ->and(Library::toLayout('not a node'))->toBeNull()
        ->and(Library::toLayout(['props' => []]))->toBeNull();
});

it('never changes the caller data', function () {
    $node = (object) ['type' => 'button', 'name' => 'Keep me'];
    Library::toLayout($node);

    expect($node->name)->toBe('Keep me');
});

it('marks the section it adds around an element', function () {
    $layout = SyncedElements\Library::toLayout((object) ['type' => 'headline']);

    expect($layout->children[0]->props->{SyncedElements\SectionUnwrap::MARK})->toBeTrue();
});
