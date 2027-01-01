<?php

declare(strict_types=1);

// The packages have no third-party code, so this replaces Composer's vendor/ folder.
spl_autoload_register(static function (string $class): void {
    foreach (['SyncedElements\\WordPress\\' => 'syncel-wordpress', 'SyncedElements\\Joomla\\' => 'syncel-joomla', 'SyncedElements\\' => 'syncel'] as $prefix => $module) {
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . "/{$module}/src/" . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short, and a missing part must not be
// found out in the middle of a save. The entry files catch this and leave the site to YOOtheme.
(static function (): void {
    $joomla = defined('_JEXEC');
    $classes = [
        'SyncedElements\\' => ['BlockStore', 'Convert', 'Dependents', 'Guard', 'LayoutJson', 'Library', 'Node', 'Picker', 'Resolver', 'SectionUnwrap', 'Texts', 'ThemeVersion', 'Translations', 'Typed', 'UsageIndex'],
        ...($joomla
            ? ['SyncedElements\\Joomla\\' => ['AdminScreen', 'BlockCategory', 'CachePurger', 'Http\\ConvertController', 'JoomlaBlockStore', 'Listener\\ConvertListener', 'Placements', 'Platform']]
            : ['SyncedElements\\WordPress\\' => ['AdminPage', 'BlockPostType', 'CachePurger', 'Http\\ConvertController', 'Listener\\ConvertListener', 'UsageIndexer', 'WpBlockStore']]),
    ];
    foreach ($classes as $namespace => $names) {
        foreach ($names as $name) {
            class_exists($namespace . $name) || interface_exists($namespace . $name) || throw new RuntimeException("Missing file: {$name}.php");
        }
    }
    // YOOtheme loads these while it builds a page, where nothing of ours could catch a parse error. Their last line says they are whole.
    foreach (['element.php', 'templates/template.php'] as $name) {
        $file = __DIR__ . '/elements/syncel_block/' . $name;
        is_file($file) && str_ends_with(rtrim((string) file_get_contents($file)), '// end') || throw new RuntimeException("Missing file or part of it: {$name}");
    }
    foreach (['syncel', $joomla ? 'syncel-joomla' : 'syncel-wordpress'] as $module) {
        $file = dirname(__DIR__) . "/{$module}/bootstrap.php";
        // Requiring a missing file ends the request; no catch would see it.
        is_file($file) && is_array(require $file) || throw new RuntimeException("Missing file: {$module}/bootstrap.php");
    }
})();
