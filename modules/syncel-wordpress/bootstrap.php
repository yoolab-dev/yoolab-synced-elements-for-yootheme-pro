<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

defined('_JEXEC') || defined('ABSPATH') || exit();

use SyncedElements\BlockStore;
use SyncedElements\Texts;

// Only on WordPress: the Joomla package never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

return [
    // "Convert to synced element" in the builder. YOOtheme's route guards apply (customizer access + CSRF header); the controller also
    // checks edit_theme_options.
    'routes' => [
        ['post', '/syncel/convert', [Http\ConvertController::class, 'convert']],
    ],

    'events' => [
        'customizer.init' => [Listener\ConvertListener::class => '@handle'],
    ],

    'actions' => [
        // Modules load on after_setup_theme, before init.
        'init' => [BlockPostType::class => '@register'],
        'admin_menu' => [AdminPage::class => '@register'],
        'save_post' => [UsageIndexer::class => [['@onSave', 10, 2]]],
        // After the block is stored; the pages using it are found through the index.
        'save_post_' . BlockPostType::TYPE => [CachePurger::class => [['@changed', 20]]],
        'trashed_post' => [CachePurger::class => '@changed'],
        'untrashed_post' => [CachePurger::class => '@changed'],
    ],

    'filters' => [
        'wp_untrash_post_status' => [BlockPostType::class => [['@untrashStatus', 10, 3]]],
    ],

    'services' => [
        WpBlockStore::class => fn(): WpBlockStore => new WpBlockStore(),
        BlockStore::class => fn(WpBlockStore $store): BlockStore => $store,
        // The user's own language, in the preview of the site too.
        Texts::class => fn(): Texts => new Texts(get_user_locale()),
        AdminPage::class => fn(WpBlockStore $store): AdminPage => new AdminPage($store),
        UsageIndexer::class => fn(): UsageIndexer => new UsageIndexer(),
        CachePurger::class => fn(): CachePurger => new CachePurger(),
        BlockPostType::class => fn(): BlockPostType => new BlockPostType(),
    ],
];
