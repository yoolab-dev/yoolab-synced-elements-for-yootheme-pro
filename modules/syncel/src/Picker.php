<?php

declare(strict_types=1);

namespace SyncedElements;

/** Options of the element's block select: label => id, with the id in the label to tell twins apart. */
final class Picker
{
    /**
     * @param list<array{id: int, title: string}> $blocks
     * @return array<string, int|string>
     */
    public static function options(array $blocks, Texts $texts = new Texts()): array
    {
        $options = [$texts->get('Pick a synced element') => ''];

        foreach ($blocks as ['id' => $id, 'title' => $title]) {
            $title = trim($title) !== '' ? trim($title) : $texts->get('Untitled');
            $options["{$title} (#{$id})"] = $id;
        }

        return $options;
    }
}
