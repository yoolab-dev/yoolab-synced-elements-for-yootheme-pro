<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Our own texts in the administrator's language: one JSON file per language in languages/, keyed by the English text, the
 * format of YOOtheme's own files. The customizer reads the same files through YOOtheme's translator (Translations).
 * A text without a translation stays English. Nothing here is escaped: that is up to the caller.
 */
final class Texts
{
    /** @var array<string, string> */
    private readonly array $strings;

    /** @param string $locale `pt_BR` (WordPress) or `pt-BR` (Joomla) */
    public function __construct(string $locale = '', ?string $folder = null)
    {
        $file = self::file($locale, $folder);
        $this->strings = $file === null ? [] : self::read($file);
    }

    /** The exact language, else another region of it (pt_PT uses pt_BR), else null: English. */
    public static function file(string $locale, ?string $folder = null): ?string
    {
        if (preg_match('/^([a-z]{2,3})(?:[_-][A-Za-z]+)*$/D', $locale, $match) !== 1) {
            return null;
        }

        $folder ??= dirname(__DIR__) . '/languages';
        $exact = $folder . '/' . str_replace('-', '_', $locale) . '.json';
        $file = is_file($exact) ? $exact : (glob("{$folder}/{$match[1]}_*.json") ?: [null])[0];

        // YOOtheme's translator fails on a file that is cut short, and the customizer with it: such a file counts as none.
        return $file !== null && self::read($file) !== [] ? $file : null;
    }

    /** $values fill the placeholders (sprintf) after the translation. */
    public function get(string $english, string|int ...$values): string
    {
        $text = $this->strings[$english] ?? $english;
        if ($values === []) {
            return $text;
        }

        try {
            return sprintf($text, ...$values);
        } catch (\ValueError|\ArgumentCountError) { // a damaged translation: a wrong or an extra placeholder
            return sprintf($english, ...$values);
        }
    }

    /** @return array<string, string> */
    private static function read(string $file): array
    {
        return is_readable($file) ? array_filter(Typed::map(json_decode((string) file_get_contents($file), true)), is_string(...)) : [];
    }
}
