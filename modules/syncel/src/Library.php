<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * YOOtheme's own library (`library.{id}` in YOOtheme's storage): saved layouts ("My Layouts",
 * type `layout`) and element presets ("My Presets", any element type), each a builder node with a
 * top-level `name`. Read-only: importing copies an entry into a new block.
 */
final class Library
{
    /** Builder structure types, from the outside in. */
    private const STRUCTURE = ['layout', 'section', 'row', 'column'];

    /**
     * @return list<array{id: string, name: string, type: string}> by name
     */
    public static function entries(mixed $library): array
    {
        $entries = [];

        foreach (is_iterable($library) ? $library : [] as $id => $node) {
            $node = self::object($node);
            if ($node === null || Node::type($node) === '') {
                continue;
            }

            $name = $node->name ?? Node::prop($node, 'name');
            $type = Node::type($node);
            $entries[] = ['id' => Typed::string($id), 'name' => is_string($name) && trim($name) !== '' ? trim($name) : $type, 'type' => $type];
        }

        usort($entries, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $entries;
    }

    /**
     * A library entry as a block layout: the builder edits a block like a page, so the root must be
     * a `layout` and every element must sit in a section, row and column.
     */
    public static function toLayout(mixed $node): ?object
    {
        $node = self::object($node);
        if ($node === null || Node::type($node) === '') {
            return null;
        }

        unset($node->name);
        $depth = array_search(Node::type($node), self::STRUCTURE, true);
        // An element (or a Sublayout) needs all four wrappers; a section needs only the layout.
        $wrappers = $depth === false ? self::STRUCTURE : array_slice(self::STRUCTURE, 0, $depth);

        foreach (array_reverse($wrappers) as $type) {
            $node = (object) ['type' => $type, 'children' => [$node]];
            // Marks the section added here, so a placed element block renders without it (Resolver).
            if ($type === 'section') {
                $node->props = (object) [SectionUnwrap::MARK => true];
            }
        }

        return $node;
    }

    /** A decoded copy, so the caller's data is never changed. */
    private static function object(mixed $node): ?object
    {
        $json = json_encode($node);
        $copy = $json !== false ? json_decode($json) : null;

        return is_object($copy) ? $copy : null;
    }
}
