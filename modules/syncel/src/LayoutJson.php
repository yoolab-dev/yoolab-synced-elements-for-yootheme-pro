<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * YOOtheme stores a builder layout in its record as one HTML comment holding the JSON:
 * - WordPress `post_content`: `{rendered HTML}\n<!--more-->\n<!-- {json} -->` (layout last);
 * - Joomla article `fulltext`: `<!-- {json} -->`.
 * The JSON is on one line. Matched like YOOtheme's own readers do (first `<!-- {…} -->` on a line),
 * so a block reads exactly what the builder reads.
 */
final class LayoutJson
{
    /** The layout JSON inside stored content, or null when the content holds no layout. */
    public static function fromContent(string $content): ?string
    {
        if (!str_contains($content, '<!--') || preg_match('/<!--\s?(\{.*\})\s?-->/', $content, $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
