<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Reads builder nodes. Props are an array on nodes the builder has prepared and an object on
 * nodes freshly decoded from JSON; both shapes are accepted.
 */
final class Node
{
    public static function type(object $node): string
    {
        $type = $node->type ?? '';

        return is_string($type) ? $type : '';
    }

    public static function prop(object $node, string $key): mixed
    {
        $props = $node->props ?? null;

        return match (true) {
            is_array($props) => $props[$key] ?? null,
            is_object($props) => $props->{$key} ?? null,
            default => null,
        };
    }

    /** Block id an instance points to (0 when none is picked or the value is not an id). */
    public static function blockId(object $node): int
    {
        $id = self::prop($node, 'block');

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? max(0, (int) $id) : 0;
    }

    /** @return list<object> */
    public static function children(object $node): array
    {
        $children = $node->children ?? [];

        return is_array($children) ? array_values(array_filter($children, 'is_object')) : [];
    }
}
