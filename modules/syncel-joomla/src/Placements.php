<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use SyncedElements\Typed;
use SyncedElements\Resolver;
use SyncedElements\UsageIndex;

/**
 * "Used in": the articles and builder modules that place each block, read when they are needed (the
 * library screen, and a block change). No index: a builder module fires no content event when it is
 * saved, so an index would miss it.
 */
final class Placements
{
    /** Layouts held in memory at a time. */
    private const BATCH = 50;

    /** @var array<int, list<array{kind: 'article'|'module', id: int, title: string}>>|null */
    private ?array $uses = null;

    /** @return list<array{kind: 'article'|'module', id: int, title: string}> */
    public function of(int $blockId): array
    {
        return $this->uses()[$blockId] ?? [];
    }

    /** @return list<int> ids of the articles placing a block */
    public function articles(int $blockId): array
    {
        return array_column(array_filter($this->of($blockId), static fn(array $use): bool => $use['kind'] === 'article'), 'id');
    }

    /**
     * Block ids placed by a stored layout: an article keeps it in a comment, a builder module as
     * plain JSON.
     *
     * @return list<int>
     */
    public static function blocks(string $kind, string $content): array
    {
        if ($kind === 'article') {
            return UsageIndex::fromContent($content);
        }
        $layout = json_decode($content);

        return is_object($layout) ? UsageIndex::collect($layout) : [];
    }

    /** @return array<int, list<array{kind: 'article'|'module', id: int, title: string}>> */
    private function uses(): array
    {
        if ($this->uses !== null) {
            return $this->uses;
        }

        $this->uses = [];
        $db = Platform::db();
        $like = ' LIKE ' . $db->quote('%"type":"' . Resolver::TYPE . '"%');

        foreach (['article' => ['#__content', 'fulltext', 'state'], 'module' => ['#__modules', 'content', 'published']] as $kind => [$table, $column, $state]) {
            // The names first, in the database's own order; then the layouts, a few at a time, so that a large site fits in memory.
            $query = Platform::query($db)
                ->select([Platform::name($db, 'id'), Platform::name($db, 'title')])
                ->from(Platform::name($db, $table))
                ->where(Platform::name($db, $column) . $like)
                ->where(Platform::name($db, $state) . ' <> ' . JoomlaBlockStore::TRASHED)
                ->order(Platform::name($db, 'title'));

            foreach (array_chunk(Platform::rows($db, $query), self::BATCH) as $rows) {
                $placed = [];
                $layouts = Platform::query($db)
                    ->select([Platform::name($db, 'id'), Platform::name($db, $column) . ' AS ' . Platform::name($db, 'layout')])
                    ->from(Platform::name($db, $table))
                    ->whereIn(Platform::name($db, 'id'), array_map(static fn(\stdClass $row): int => Typed::int($row->id), $rows));
                foreach (Platform::rows($db, $layouts) as $row) {
                    $placed[Typed::int($row->id)] = self::blocks($kind, Typed::string($row->layout));
                }
                foreach ($rows as $row) {
                    $id = Typed::int($row->id);
                    foreach ($placed[$id] ?? [] as $block) {
                        $this->uses[$block][] = ['kind' => $kind, 'id' => $id, 'title' => Typed::string($row->title)];
                    }
                }
            }
        }

        return $this->uses;
    }
}
