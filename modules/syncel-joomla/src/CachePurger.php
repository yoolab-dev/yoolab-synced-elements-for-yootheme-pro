<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\Event\Event;
use SyncedElements\Dependents;

/**
 * When a block is saved, trashed or restored, the pages showing it are stale in Joomla's caches:
 * saving an article cleans the content cache, but not the page cache nor builder modules. Then
 * announces the change, so other tools (static export, CDN purge) can follow:
 *
 *     onSyncelBlockChanged, arguments: block (int), articles (list<int>)
 */
final class CachePurger
{
    private const GROUPS = ['page', 'com_content', 'com_modules', 'mod_yootheme_builder'];

    public function __construct(private readonly BlockCategory $category, private readonly JoomlaBlockStore $store) {}

    /** @param list<int> $articleIds articles that changed; those that are no blocks are ignored */
    public function changed(array $articleIds): void
    {
        if ($this->category->id() === 0) {
            return;
        }
        $blocks = array_filter($articleIds, fn(int $id): bool => $this->store->find($id) !== null);
        if ($blocks === []) {
            return;
        }

        $factory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);
        foreach (self::GROUPS as $group) {
            $factory->createCacheController('callback', ['defaultgroup' => $group])->clean($group);
        }

        $app = Factory::getApplication();
        if (!$app instanceof CMSApplication) {
            return;
        }
        $placements = new Placements();
        foreach ($blocks as $block) {
            $articles = Dependents::of($block, $placements->articles(...), fn(int $id): bool => $this->store->find($id) !== null);
            $app->getDispatcher()->dispatch('onSyncelBlockChanged', new Event('onSyncelBlockChanged', ['block' => $block, 'articles' => $articles]));
        }
    }
}
