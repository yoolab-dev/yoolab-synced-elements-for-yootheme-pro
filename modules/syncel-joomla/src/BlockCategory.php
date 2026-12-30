<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use SyncedElements\Typed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * The article category that holds the blocks. Only articles in it can be blocks.
 *
 * Its id is kept in this plugin's params, never looked up by title or alias: a category of the
 * site's own that happens to have the same name must not become a source of blocks. Created with
 * the first block.
 */
final class BlockCategory
{
    private const PARAM = 'category';

    /** Marks the category, so build/joomla/script.php finds it again after an uninstall and a new install. */
    public const NOTE = 'Yoolab Synced Elements for YOOtheme Pro';

    /** Joomla's "Special" access level (authors and up). */
    private const SPECIAL = 3;

    private ?int $id = null;

    /** Category id, 0 before the first block. */
    public function id(): int
    {
        return $this->id ??= max(0, Typed::int($this->params()->get(self::PARAM)));
    }

    /** Category id, creating the category when there is none or it was deleted. */
    public function ensure(): int
    {
        if ($this->id() > 0 && $this->exists($this->id())) {
            return $this->id();
        }

        $app = Factory::getApplication();
        if (!$app instanceof CMSApplication) {
            return 0;
        }

        $model = $app->bootComponent('com_categories')->getMVCFactory()->createModel('Category', 'Administrator', ['ignore_request' => true]);
        if ($model === null) {
            return 0;
        }
        $saved = $model->save([
            'id' => 0,
            'title' => 'Synced Elements',
            // Unique, so a category of the site's own with the same name never blocks this one.
            'alias' => 'synced-elements-' . bin2hex(random_bytes(4)),
            'extension' => 'com_content',
            'parent_id' => 1,
            'published' => 1,
            'access' => $this->access(),
            'language' => '*',
            'description' => '',
            'note' => self::NOTE,
            'params' => [],
            'metadata' => [],
        ]);
        $id = $saved ? Typed::int($model->getState('category.id')) : 0;
        if ($id === 0) {
            error_log('event=syncel.category_failed level=ERROR reason=' . json_encode((string) $model->getError()));

            return 0;
        }

        $this->remember($id);

        return $this->id = $id;
    }

    /** Access level of the category and of new blocks: "Special", or "Public" on a site that deleted it. */
    public function access(): int
    {
        $db = self::db();
        $level = self::SPECIAL;
        $query = $db->createQuery()->select('COUNT(*)')->from($db->quoteName('#__viewlevels'))
            ->where($db->quoteName('id') . ' = :id')->bind(':id', $level, ParameterType::INTEGER);

        return Typed::int($db->setQuery($query)->loadResult()) > 0 ? self::SPECIAL : 1;
    }

    private function exists(int $id): bool
    {
        $db = self::db();
        $query = $db->createQuery()->select('COUNT(*)')->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
            ->bind(':id', $id, ParameterType::INTEGER);

        return Typed::int($db->setQuery($query)->loadResult()) > 0;
    }

    /** Read from the table, not from PluginHelper: its cached copy may predate the category. */
    private function params(): Registry
    {
        $db = self::db();
        $query = $db->createQuery()->select($db->quoteName('params'))->from($db->quoteName('#__extensions'))->where(self::row($db));

        return new Registry($db->setQuery($query)->loadResult());
    }

    private function remember(int $id): void
    {
        $db = self::db();
        $params = $this->params();
        $params->set(self::PARAM, $id);
        $json = $params->toString();
        $db->setQuery($db->createQuery()->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = :params')->where(self::row($db))
            ->bind(':params', $json))->execute();

        Factory::getContainer()->get(CacheControllerFactoryInterface::class)
            ->createCacheController('callback', ['defaultgroup' => 'com_plugins'])->clean('com_plugins');
    }

    /** @return list<string> */
    private static function row(DatabaseInterface $db): array
    {
        return [
            $db->quoteName('type') . ' = ' . $db->quote('plugin'),
            $db->quoteName('folder') . ' = ' . $db->quote('system'),
            $db->quoteName('element') . ' = ' . $db->quote('syncel'),
        ];
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
