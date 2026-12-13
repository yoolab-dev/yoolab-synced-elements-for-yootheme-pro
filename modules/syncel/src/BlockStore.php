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
}
