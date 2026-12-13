<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * YOOtheme stores a builder layout in the content of its record as one HTML comment,
 * `<!-- {json} -->` (WordPress `post_content`, Joomla article `fulltext`).
 */
final class LayoutJson
{
    /** The layout JSON inside stored content, or null when the content holds no layout. */
    public static function fromContent(string $content): ?string
    {
        if (preg_match('/^\s*<!--\s*(\{.*\})\s*-->/s', $content, $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
