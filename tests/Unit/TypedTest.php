<?php

declare(strict_types=1);

use SyncedElements\Typed;

// Typed reads what a request, the database or a CMS hands over as "mixed". What is not of the wanted kind becomes the
// empty value, never a fault and never a guess.

it('reads a number, and nothing else, as an integer', function (mixed $value, int $number) {
    expect(Typed::int($value))->toBe($number);
})->with([
    'an integer' => [7, 7],
    'digits' => ['12', 12],
    'a negative number' => ['-3', -3],
    'a decimal' => ['4.9', 4],
    'text' => ['abc', 0],
    'text after digits' => ['7abc', 0],
    'nothing' => [null, 0],
    'a list' => [[7], 0],
    'true' => [true, 0],
]);

it('reads text, a number or a Stringable as text, and nothing else', function (mixed $value, string $text) {
    expect(Typed::string($value))->toBe($text);
})->with([
    'text' => ['abc', 'abc'],
    'an integer' => [5, '5'],
    'a decimal' => [1.5, '1.5'],
    'true' => [true, '1'],
    'a Stringable' => [new class {
        public function __toString(): string
        {
            return 'from an object';
        }
    }, 'from an object'],
    'nothing' => [null, ''],
    'a list' => [['abc'], ''],
    'another object' => [new stdClass(), ''],
]);

it('reads a list or an object as a map with text keys, and nothing else', function (mixed $value, array $map) {
    expect(Typed::map($value))->toBe($map);
})->with([
    'a map' => [['a' => 1, 'b' => [2]], ['a' => 1, 'b' => [2]]],
    'a list' => [['x', 'y'], ['0' => 'x', '1' => 'y']],
    'an object' => [(object) ['a' => 1, 'b' => null], ['a' => 1, 'b' => null]],
    'text' => ['a=1', []],
    'nothing' => [null, []],
]);
