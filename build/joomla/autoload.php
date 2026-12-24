<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

// PSR-4 autoloader for the plugin's own classes. The Joomla package has no third-party code, so it
// ships this instead of Composer's vendor/: the Joomla Extensions Directory wants a GPL notice in
// every PHP file (rule PH1), and Composer's generated files carry none.
spl_autoload_register(static function (string $class): void {
    // Longest prefix first: SyncedElements\ would also match SyncedElements\Joomla\.
    $folders = [
        'SyncedElements\\Joomla\\' => __DIR__ . '/modules/syncel-joomla/src/',
        'SyncedElements\\' => __DIR__ . '/modules/syncel/src/',
    ];

    foreach ($folders as $prefix => $folder) {
        if (str_starts_with($class, $prefix)) {
            $file = $folder . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
