<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object>         $children  the block's content, injected at preload
 * @var \YOOtheme\Builder    $builder
 * @var \YOOtheme\View       $this
 */

use SyncedElements\BlockStore;
use SyncedElements\Guard;
use SyncedElements\Node;
use SyncedElements\Resolver;
use SyncedElements\Texts;

defined('_JEXEC') || defined('ABSPATH') || exit();

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- runs inside YOOtheme's View::render(), not in the global scope

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$id = Node::blockId((object) ['props' => $props]);
$error = is_string($props['error'] ?? null) ? $props['error'] : '';

if ($children === [] && !$isCustomizer) {
    // Visitors get nothing; a fixed comment (no user data) helps whoever reads the source.
    if ($error !== '') {
        echo '<!-- syncel: ' . $this->e($error) . ' -->'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- View::e() escapes; the core also runs on Joomla
    }

    return;
}

$el = $this->el('div', ['class' => ['syncel-block'], 'data-syncel-block' => (string) $id]);
echo $el($props, $attrs); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- YOOtheme's HtmlElement escapes attribute values

if ($isCustomizer) {
    // The administrator's language, which may not be the language of the page.
    $texts = Guard::run('texts', static fn(): Texts => \YOOtheme\app(Texts::class), new Texts());
    $message = match (true) {
        $id === 0 => $texts->get('Pick a synced element in this element\'s settings.'),
        $error === Resolver::CYCLE => $texts->get('Synced element #%d is placed inside itself.', $id),
        $error === Resolver::DEPTH => $texts->get('Too many nested synced elements.'),
        $error === Resolver::LIMIT => $texts->get('Too many synced elements on this page (at most %d).', Resolver::MAX_INSTANCES),
        $error !== '' => $texts->get('Synced element #%d is not available: it was deleted, trashed or is a draft.', $id),
        default => '',
    };

    if ($message !== '') {
        echo '<div class="uk-placeholder uk-margin-remove">' . $this->e($message) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- View::e() escapes
    }

    // The block is shared: it opens in its own builder, and closing that comes back here. Also
    // offered for a cycle or a draft: the original is where those get fixed.
    $edit = $id > 0 ? Guard::run('edit link', static fn(): ?string => \YOOtheme\app(BlockStore::class)->editUrl($id)) : null;
    if ($edit !== null) {
        $href = $this->e($edit);
        echo '<div class="syncel-toolbar uk-margin-small-bottom uk-text-right"><a class="uk-button uk-button-default uk-button-small" target="_top" href="' . $href . '">' . $this->e($texts->get('Edit original')) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- View::e() escaped the URL and the text
    }
}

echo $builder->render($children); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML rendered by the YOOtheme builder, escaped by each element template
echo $el->end(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- closing tag
// end
