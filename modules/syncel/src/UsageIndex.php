<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Which blocks a layout places. Feeds the "Used in" index and the cache purge. Nested blocks are
 * not followed: a block's own instances are indexed on the block's record.
 */
final class UsageIndex
{
    /** Places named per block in the list of blocks; the rest is a number. A page of names helps nobody, and each one costs memory. */
    public const SHOWN = 20;

    /** Places named on the screen that asks before a block goes to the trash. */
    public const SHOWN_BEFORE_TRASH = 100;

    /** @return list<int> block ids, unique, ascending */
    public static function collect(object $layout): array
    {
        $ids = [];
        $stack = [$layout];

        while ($stack !== []) {
            $node = array_pop($stack);

            if (Node::type($node) === Resolver::TYPE) {
                $id = Node::blockId($node);
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }

            array_push($stack, ...Node::children($node));
        }

        sort($ids);

        return $ids;
    }

    /** @return list<int> block ids placed by stored content (`<!-- {json} -->`) */
    public static function fromContent(string $content): array
    {
        $json = LayoutJson::fromContent($content);
        $layout = $json !== null ? json_decode($json) : null;

        return is_object($layout) ? self::collect($layout) : [];
    }

    /**
     * Builder templates and library entries placing each block: block id => list of labels.
     *
     * @param mixed $templates YOOtheme storage `templates` (id => {name, layout, ...})
     * @param mixed $library   YOOtheme storage `library` (id => node with a name)
     * @return array<int, list<string>>
     */
    public static function inStorage(mixed $templates, mixed $library, Texts $texts = new Texts()): array
    {
        $uses = [];

        foreach (is_iterable($templates) ? $templates : [] as $template) {
            $template = is_array($template) || is_object($template) ? (array) $template : [];
            $layout = Library::toLayout($template['layout'] ?? null);
            $name = is_string($template['name'] ?? null) ? $template['name'] : $texts->get('Untitled');
            foreach ($layout !== null ? UsageIndex::collect($layout) : [] as $id) {
                $uses[$id][] = $texts->get('Template: %s', $name);
            }
        }

        $names = array_column(Library::entries($library), 'name', 'id');
        foreach (is_iterable($library) ? $library : [] as $key => $node) {
            $layout = Library::toLayout($node);
            foreach ($layout !== null ? UsageIndex::collect($layout) : [] as $id) {
                $uses[$id][] = $texts->get('Library: %s', $names[Typed::string($key)] ?? Typed::string($key));
            }
        }

        return $uses;
    }
}
