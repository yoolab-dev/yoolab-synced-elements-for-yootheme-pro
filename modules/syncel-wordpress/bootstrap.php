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
        'admin_menu' => [AdminPage::class => '@register'],
        'save_post' => [UsageIndexer::class => [['@index', 10, 2]]],
    ],

    'services' => [
        WpBlockStore::class => fn(): WpBlockStore => new WpBlockStore(),
        BlockStore::class => fn(WpBlockStore $store): BlockStore => $store,
        AdminPage::class => fn(WpBlockStore $store): AdminPage => new AdminPage($store),
        UsageIndexer::class => fn(): UsageIndexer => new UsageIndexer(),
    ],
];
