<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object>         $children  the block's content, injected at preload
 * @var \YOOtheme\Builder    $builder
 * @var \YOOtheme\View       $this
 */

use SyncedElements\BlockStore;
use SyncedElements\Resolver;

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$id = is_numeric($props['block'] ?? null) ? (int) $props['block'] : 0;
$error = is_string($props['error'] ?? null) ? $props['error'] : '';

if ($children === [] && !$isCustomizer) {
    // Visitors get nothing; a fixed comment (no user data) helps whoever reads the source.
    if ($error !== '') {
        echo '<!-- syncel: ' . $this->e($error) . ' -->';
    }

    return;
}

$el = $this->el('div', ['class' => ['syncel-block'], 'data-syncel-block' => (string) $id]);
echo $el($props, $attrs);

if ($isCustomizer) {
    $message = match (true) {
        $id === 0 => 'Pick a synced element in this element\'s settings.',
        $error === Resolver::CYCLE => "Synced element #{$id} is placed inside itself.",
        $error === Resolver::DEPTH => 'Too many nested synced elements.',
        $error !== '' => "Synced element #{$id} is not available: it was deleted or is not published.",
        default => '',
    };

    if ($message !== '') {
        echo '<div class="uk-placeholder uk-margin-remove">' . $this->e($message) . '</div>';
    }

    // The block is shared: it opens in its own builder, and closing that comes back here. Also
    // offered for a cycle or a draft: the original is where those get fixed.
    $edit = $id > 0 ? \YOOtheme\app(BlockStore::class)->editUrl($id) : null;
    if ($edit !== null) {
        echo '<div class="syncel-toolbar uk-margin-small-bottom uk-text-right"><a class="uk-button uk-button-default uk-button-small" target="_top" href="'
            . $this->e($edit) . '">Edit original</a></div>';
    }
}

echo $builder->render($children);
echo $el->end();
