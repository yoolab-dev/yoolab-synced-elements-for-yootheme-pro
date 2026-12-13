<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Every record whose output changes when a block changes: the records placing it, and, when one
 * of those is itself a block, the records placing that block, up to the nesting limit.
 */
final class Dependents
{
    /**
     * @param \Closure(int): list<int> $placedIn ids of the records that place a block
     * @param \Closure(int): bool      $isBlock  whether a record is a block
     * @return list<int> record ids, each once, the changed block excluded
     */
    public static function of(int $blockId, \Closure $placedIn, \Closure $isBlock): array
    {
        $found = [];
        $seen = [$blockId => true];
        $level = [$blockId];

        for ($depth = 0; $level !== [] && $depth < Resolver::MAX_DEPTH; $depth++) {
            $next = [];
            foreach ($level as $block) {
                foreach ($placedIn($block) as $id) {
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    $found[] = $id;
                    if ($isBlock($id)) {
                        $next[] = $id;
                    }
                }
            }
            $level = $next;
        }

        return $found;
    }
}
