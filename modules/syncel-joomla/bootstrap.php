<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use SyncedElements\BlockStore;
use SyncedElements\NoBlockStore;

// Only on Joomla: the WordPress package never ships this module, but guard anyway.
if (!class_exists(\Joomla\CMS\Factory::class)) {
    return [];
}

// The Joomla adapter (block store, library view, usage table) arrives in 0.3.0. Until then every
// instance renders as missing instead of failing.
return [
    'services' => [
        BlockStore::class => fn(): BlockStore => new NoBlockStore(),
    ],
];
