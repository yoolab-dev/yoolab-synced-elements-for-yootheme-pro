<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use SyncedElements\Typed;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use SyncedElements\Resolver;
use SyncedElements\UsageIndex;

/**
 * "Used in": the articles and builder modules that place each block, read when they are needed (the
 * library screen, and a block change). No index: a builder module fires no content event when it is
 * saved, so an index would miss it.
 */
final class Placements
{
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
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $like = ' LIKE ' . $db->quote('%"type":"' . Resolver::TYPE . '"%');

        foreach (['article' => ['#__content', 'fulltext', 'state'], 'module' => ['#__modules', 'content', 'published']] as $kind => [$table, $column, $state]) {
            $query = $db->createQuery()
                ->select([$db->quoteName('id'), $db->quoteName('title'), $db->quoteName($column) . ' AS ' . $db->quoteName('layout')])
                ->from($db->quoteName($table))
                ->where($db->quoteName($column) . $like)
                ->where($db->quoteName($state) . ' <> ' . JoomlaBlockStore::TRASHED)
                ->order($db->quoteName('title'));

            foreach ($db->setQuery($query)->loadObjectList() as $row) {
                foreach (self::blocks($kind, Typed::string($row->layout)) as $block) {
                    $this->uses[$block][] = ['kind' => $kind, 'id' => Typed::int($row->id), 'title' => Typed::string($row->title)];
                }
            }
        }

        return $this->uses;
    }
}
