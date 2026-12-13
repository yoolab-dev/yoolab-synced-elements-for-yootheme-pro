<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Where synced elements ("blocks") are stored: one record per block, holding a builder layout.
 * One implementation per CMS. Reads only the plugin's own records, never another content type.
 */
interface BlockStore
{
    /** Builder JSON of a block, or null when it does not exist, is not a block or is not usable. */
    public function layout(int $id): ?string;

    /** @return list<array{id: int, title: string}> blocks for the picker, by title */
    public function all(): array;

    /**
     * Customizer URL that opens the block in the builder. Closing it goes to `$return`, or by
     * default back to the page being previewed. Null when the block does not exist or the current
     * user may not edit it.
     */
    public function editUrl(int $id, string $return = ''): ?string;
}
