<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * "Convert to synced element" from the builder: checks the node the customizer script sent and
 * turns it into a block layout. CMS-neutral; the CMS route checks rights, stores the block and
 * answers the script.
 */
final class Convert
{
    /** Largest node accepted, as JSON. A page section is a few kilobytes. */
    public const MAX_BYTES = 1_000_000;

    public const MAX_TITLE = 200;

    public const DEFAULT_TITLE = 'Synced element';

    /** Builder type names are identifiers (`headline`, `section`, `my_plugin_element`). */
    private const TYPE_PATTERN = '/^[a-z][a-z0-9_-]{0,63}$/';

    /**
     * The block layout for a node, or null when the node cannot become a block: not an object,
     * too large, not a builder type, the page itself (`layout`), or already an instance.
     */
    public static function layout(mixed $node): ?object
    {
        if (!is_array($node) && !is_object($node)) {
            return null;
        }

        $json = json_encode($node);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return null;
        }

        $decoded = json_decode($json);
        if (!is_object($decoded)) {
            return null;
        }

        $type = Node::type($decoded);
        if (preg_match(self::TYPE_PATTERN, $type) !== 1 || $type === 'layout' || $type === Resolver::TYPE) {
            return null;
        }

        return Library::toLayout($decoded);
    }

    /** The block title: trimmed, at most MAX_TITLE characters, a default when empty. */
    public static function title(mixed $title): string
    {
        $title = is_string($title) ? trim(preg_replace('/\s+/u', ' ', $title) ?? '') : '';

        return $title === '' ? self::DEFAULT_TITLE : mb_substr($title, 0, self::MAX_TITLE);
    }
}
