<?php

declare(strict_types=1);

namespace SyncedElements;

/*
 * An instance of a synced element: the page stores only the block id and its own settings. The
 * block's layout is injected as this node's children while the page renders (preload, render
 * context only), so it is never written into the page and never shown in the page's builder tree.
 */
$options = ['Pick a synced element' => ''];
// The list is only needed in the customizer; element.php also loads on visitor requests.
if (\YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')) {
    $options = Picker::options(\YOOtheme\app(BlockStore::class)->all());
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
            // Nodes are decoded JSON; another node class would render nothing rather than fail.
            if (($params['context'] ?? null) === 'render' && $node instanceof \stdClass) {
                \YOOtheme\app(Resolver::class)->inject($node, $params);
            }
        },
    ],
    'fields' => [
        'block' => [
            'label' => 'Synced element',
            'description' => 'Editing a synced element changes every page where it is placed. Use "Edit original" in the preview to open it.',
            'type' => 'select',
            'options' => $options,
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
                ['title' => 'Content', 'fields' => ['block']],
                ['title' => 'Settings', 'fields' => ['margin_top', 'margin_bottom', 'maxwidth', 'block_align', 'visibility']],
                '${builder.advanced}',
            ],
        ],
    ],
];
