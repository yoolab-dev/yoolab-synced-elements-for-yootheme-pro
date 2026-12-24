<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * A section converted into a synced element ("Convert to synced element" in the builder) is stored
 * as an instance inside a wrapper section, because an instance is an element and elements live in
 * section > row > column. Rendered as is, the block's own section would sit inside the wrapper.
 *
 * Runs as a global post-`render` transform: by then the wrapper's children are transformed, so the
 * block's sections are injected and their dynamic content is resolved. A marked wrapper whose only
 * content is one instance showing sections becomes that instance: the block's sections render
 * directly in the page. Unmarked sections, an instance next to other content, a missing block, or a
 * block that is not made of sections keep the normal nesting.
 */
final class SectionUnwrap
{
    /** Prop set on the wrapper by the convert script. */
    public const MARK = 'syncel_wrap';

    /** @param array<string, mixed> $params */
    public static function apply(object $node, array $params = []): void
    {
        if (Node::type($node) !== 'section' || !Node::prop($node, self::MARK)) {
            return;
        }

        $instance = self::only(self::only(self::only($node, 'row'), 'column'), Resolver::TYPE);
        $sections = $instance !== null ? Node::children($instance) : [];
        if ($sections === [] || array_filter($sections, static fn(object $s): bool => Node::type($s) !== 'section') !== []) {
            return;
        }

        foreach (array_keys(get_object_vars($node)) as $key) {
            unset($node->{$key});
        }
        foreach (get_object_vars($instance) as $key => $value) {
            $node->{$key} = $value;
        }
    }

    /** The node's only child, if it has exactly one and of that type. */
    private static function only(?object $node, string $type): ?object
    {
        $children = $node !== null ? Node::children($node) : [];

        return count($children) === 1 && Node::type($children[0]) === $type ? $children[0] : null;
    }
}
