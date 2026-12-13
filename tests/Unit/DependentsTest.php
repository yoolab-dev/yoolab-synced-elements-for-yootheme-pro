<?php

declare(strict_types=1);

use SyncedElements\Dependents;
use SyncedElements\Resolver;

it('follows blocks placed in other blocks, each record once', function () {
    // Block 1 is in page 10 and block 2; block 2 is in pages 10 and 11 and in block 1 (a cycle).
    $placedIn = static fn(int $id): array => [1 => [10, 2], 2 => [10, 11, 1]][$id] ?? [];
    $isBlock = static fn(int $id): bool => $id < 10;

    expect(Dependents::of(1, $placedIn, $isBlock))->toBe([10, 2, 11])
        ->and(Dependents::of(5, $placedIn, $isBlock))->toBe([]);
});

it('stops at the nesting limit', function () {
    // A chain of blocks 1 → 2 → 3 … each placed in the next.
    $placedIn = static fn(int $id): array => [$id + 1];
    $found = Dependents::of(1, $placedIn, static fn(int $id): bool => true);

    expect($found)->toHaveCount(Resolver::MAX_DEPTH)
        ->and($found[0])->toBe(2);
});
