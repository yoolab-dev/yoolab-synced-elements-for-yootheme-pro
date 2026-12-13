<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Minimum YOOtheme Pro version: the latest stable release when 0.1.0 shipped, the only one tested.
 * It also excludes 5.0.0–5.0.52, which have an unauthenticated remote code execution in the image
 * handler (CVE-2026-102785, CVSS 10).
 * An unknown or malformed version fails closed.
 */
final class ThemeVersion
{
    public const MINIMUM = '5.0.58';

    public static function supported(mixed $version): bool
    {
        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+(?:[.-][0-9A-Za-z.-]+)?$/', $version) !== 1) {
            return false;
        }

        // A pre-release of the minimum itself (5.0.58-beta) predates the release.
        return version_compare($version, self::MINIMUM, '>=');
    }

    /** Structured WARN line; the version is the theme's, never user input. */
    public static function logLine(mixed $version): string
    {
        $found = is_string($version) && preg_match('/^[0-9A-Za-z.-]{1,32}$/', $version) === 1 ? $version : 'unknown';

        return sprintf('event=syncel.unsupported_yootheme level=WARN version=%s minimum=%s', $found, self::MINIMUM);
    }
}
