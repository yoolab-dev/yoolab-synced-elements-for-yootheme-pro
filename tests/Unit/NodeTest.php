<?php

declare(strict_types=1);

use SyncedElements\Node;

// Node reads what the builder hands over. Stored layouts can be edited by hand, so every field can be anything.

it('reads the type only when it is text', function (mixed $type, string $read) {
    expect(Node::type((object) ['type' => $type]))->toBe($read);
})->with([
    'text' => ['section', 'section'],
    'a number' => [7, ''],
    'a list' => [['section'], ''],
    'nothing' => [null, ''],
]);

it('has no type without the field', function () {
    expect(Node::type(new stdClass()))->toBe('');
});

it('reads a prop from props as a list or as an object, and nothing from anything else', function (mixed $props, mixed $read) {
    expect(Node::prop((object) ['props' => $props], 'block'))->toBe($read);
})->with([
    'a list' => [['block' => 7], 7],
    'an object' => [(object) ['block' => '7'], '7'],
    'a list without it' => [['other' => 1], null],
    'an object without it' => [(object) ['other' => 1], null],
    'text' => ['block', null],
    'nothing' => [null, null],
]);

it('reads the number of the synced element only from a whole number', function (mixed $block, int $id) {
    expect(Node::blockId((object) ['props' => ['block' => $block]]))->toBe($id);
})->with([
    'an integer' => [7, 7],
    'digits' => ['12', 12],
    'zero' => [0, 0],
    'a negative integer' => [-3, 0],
    'a negative text' => ['-3', 0],
    'a decimal' => [1.5, 0],
    'digits and text' => ['7abc', 0],
    'a space before digits' => [' 7', 0],
    'true' => [true, 0],
    'a list' => [[7], 0],
    'nothing' => [null, 0],
]);

it('gives the children that are nodes, numbered from zero', function () {
    $a = (object) ['type' => 'a'];
    $b = (object) ['type' => 'b'];

    expect(Node::children((object) ['children' => ['x', $a, null, 5, $b]]))->toBe([$a, $b])
        ->and(Node::children((object) ['children' => [3 => $a, 'k' => $b]]))->toBe([$a, $b])
        ->and(Node::children((object) ['children' => 'none']))->toBe([])
        ->and(Node::children(new stdClass()))->toBe([]);
});
