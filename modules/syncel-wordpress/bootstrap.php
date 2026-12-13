<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\BlockStore;

// Only on WordPress: the Joomla package never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

return [
    'actions' => [
        // Modules load on after_setup_theme, before init.
        'init' => [BlockPostType::class => '@register'],
    ],

    'services' => [
        BlockStore::class => fn(): BlockStore => new WpBlockStore(),
    ],
];
