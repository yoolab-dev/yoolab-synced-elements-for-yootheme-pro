<?php

declare(strict_types=1);

namespace SyncedElements;

defined('_JEXEC') || defined('ABSPATH') || exit();

/*
 * An instance of a synced element: the page stores only the block id and its own settings. The
 * block's layout is injected as this node's children while the page renders (preload, render
 * context only), so it is never written into the page and never shown in the page's builder tree.
 */
$syncel_options = ['Pick a synced element' => ''];
// The list is only needed in the customizer; element.php also loads on visitor requests.
if (\YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')) {
    $syncel_options = Guard::run('picker', static fn(): array => Picker::options(\YOOtheme\app(BlockStore::class)->all(), \YOOtheme\app(Texts::class)), $syncel_options);
}

return [
    'name' => Resolver::TYPE,
    'title' => 'Synced Element',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'templates' => ['render' => __DIR__ . '/templates/template.php'],
    'transforms' => [
        'preload' => static function (object $node, array $params): void {
            // Nodes are decoded JSON; another node class is left alone rather than fail.
            if (!$node instanceof \stdClass) {
                return;
            }
            // After a fault the page shows nothing here, and a save keeps the reference.
            Guard::run('synced element', static fn() => match ($params['context'] ?? null) {
                'render' => \YOOtheme\app(Resolver::class)->inject($node, $params),
                'save' => \YOOtheme\app(Resolver::class)->detach($node, $params),
                default => null,
            });
        },
    ],
    'fields' => [
        'block' => [
            'label' => 'Synced element',
            'description' => 'Editing a synced element changes every page where it is placed. Use "Edit original" in the preview to open it.',
            'type' => 'select',
            'options' => $syncel_options,
        ],
        'detach' => [
            'label' => 'Detach',
            'description' => 'On the next save, replace this element with a copy of the synced element as a Sublayout: this page stops following the original. Reload the builder after saving to edit the copy. Section settings such as backgrounds are not copied.',
            'type' => 'checkbox',
            'text' => 'Detach on save',
        ],
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'maxwidth' => '${builder.maxwidth}',
        'block_align' => '${builder.block_align}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'css' => ['label' => 'CSS', 'type' => 'editor', 'editor' => 'code', 'mode' => 'css', 'attrs' => ['debounce' => 500]],
        'transform' => '${builder.transform}',
        'source' => '${builder.source}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['block', 'detach']],
                ['title' => 'Settings', 'fields' => ['margin_top', 'margin_bottom', 'maxwidth', 'block_align', 'visibility']],
                '${builder.advanced}',
            ],
        ],
    ],
];
// end
