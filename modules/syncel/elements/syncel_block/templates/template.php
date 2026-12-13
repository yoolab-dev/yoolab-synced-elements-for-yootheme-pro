<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object>         $children  the block's content, injected at preload
 * @var \YOOtheme\Builder    $builder
 * @var \YOOtheme\View       $this
 */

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
        $id === 0 => 'Enter the id of a synced element in this element\'s settings.',
        $error === Resolver::CYCLE => "Synced element #{$id} is placed inside itself.",
        $error === Resolver::DEPTH => 'Too many nested synced elements.',
        $error !== '' => "Synced element #{$id} no longer exists.",
        default => '',
    };

    if ($message !== '') {
        echo '<div class="uk-placeholder uk-margin-remove">' . $this->e($message) . '</div>';
    }
}

echo $builder->render($children);
echo $el->end();
