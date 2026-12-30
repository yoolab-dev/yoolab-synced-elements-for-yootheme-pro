<?php

declare(strict_types=1);

namespace SyncedElements;

/** Values from requests, stored layouts and the CMS, read as the type they should have. Anything else counts as empty. */
final class Typed
{
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public static function string(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /** @return array<string, mixed> */
    public static function map(mixed $value): array
    {
        $map = [];
        foreach (is_object($value) ? get_object_vars($value) : (is_array($value) ? $value : []) as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }
}
