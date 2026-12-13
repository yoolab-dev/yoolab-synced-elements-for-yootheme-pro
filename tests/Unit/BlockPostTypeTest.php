<?php

declare(strict_types=1);

use SyncedElements\WordPress\BlockPostType;

it('renders only blocks of its own type in a usable status', function (string $type, string $status, bool $ok) {
    expect(BlockPostType::accepts($type, $status))->toBe($ok);
})->with([
    'private block' => ['syncel_block', 'private', true],
    'published block' => ['syncel_block', 'publish', true],
    'draft block' => ['syncel_block', 'draft', false],
    'trashed block' => ['syncel_block', 'trash', false],
    'private page' => ['page', 'private', false],
    'published post' => ['post', 'publish', false],
    'other plugin form' => ['bfforms_form', 'private', false],
]);
