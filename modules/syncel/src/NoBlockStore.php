<?php

declare(strict_types=1);

namespace SyncedElements;

/** Store for a CMS without an adapter yet (Joomla until 0.2.0): every block is missing. */
final class NoBlockStore implements BlockStore
{
    public function layout(int $id): ?string
    {
        return null;
    }

    public function all(): array
    {
        return [];
    }

    public function editUrl(int $id, string $return = ''): ?string
    {
        return null;
    }
}
