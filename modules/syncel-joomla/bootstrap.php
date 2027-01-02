<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

defined('_JEXEC') || defined('ABSPATH') || exit();

use SyncedElements\BlockStore;
use SyncedElements\Texts;

// Only on Joomla: the WordPress package never ships this module, but guard anyway.
if (!class_exists(\Joomla\CMS\Factory::class)) {
    return [];
}

return [
    // "Convert to synced element" in the builder. YOOtheme's route guards apply (customizer access
    // + CSRF header); the controller also checks the right to create articles.
    'routes' => [
        ['post', '/syncel/convert', [Http\ConvertController::class, 'convert']],
    ],

    'events' => [
        'customizer.init' => [Listener\ConvertListener::class => '@handle'],
    ],

    // The library screen, the menu entry and the cache purge are subscribed by the plugin class:
    // YOOtheme does not start on every administrator page.
    'services' => [
        JoomlaBlockStore::class => fn(): JoomlaBlockStore => new JoomlaBlockStore(new BlockCategory()),
        BlockStore::class => fn(JoomlaBlockStore $store): BlockStore => $store,
        Texts::class => fn(): Texts => new Texts(Platform::locale()),
        AdminScreen::class => fn(JoomlaBlockStore $store): AdminScreen => new AdminScreen($store),
    ],
];
