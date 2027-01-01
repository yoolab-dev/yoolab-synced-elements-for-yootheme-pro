<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use SyncedElements\Typed;

/**
 * What Joomla hands out without saying what it is: a container without types, a quoted name declared "array|string",
 * rows declared "mixed", a component that may have no models. Each value is checked here, once, where it enters.
 */
final class Platform
{
    /**
     * The administrator's language. In the preview, a page of the site, Joomla speaks the site's language: there it is the
     * one this user chose for the administration, or the administration's default.
     */
    public static function locale(): string
    {
        $app = Factory::getApplication();
        if ($app->isClient('administrator')) {
            return $app->getLanguage()->getTag();
        }
        $own = Typed::string($app->getIdentity()?->getParam('admin_language'));

        return $own !== '' ? $own : Typed::string(ComponentHelper::getParams('com_languages')->get('administrator'));
    }

    /** Joomla's database. The container declares no type for what it hands out. */
    public static function db(): DatabaseInterface
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db instanceof DatabaseInterface ? $db : throw new \UnexpectedValueException('Joomla has no database');
    }

    /** A new query. Joomla 5.4's DatabaseInterface has no createQuery(), only its drivers have it; Joomla 6 declares it. */
    public static function query(DatabaseInterface $db): QueryInterface
    {
        return $db instanceof DatabaseDriver ? $db->createQuery() : $db->getQuery(true);
    }

    /** quoteName() declares "array|string" whatever it is given; one name gives one string. */
    public static function name(DatabaseInterface $db, string $name): string
    {
        $quoted = $db->quoteName($name);

        return is_string($quoted) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
    }

    /**
     * The rows of a query. loadObjectList() declares "mixed": a result that is no list gives no rows, and what is no row
     * is left out.
     *
     * @return list<\stdClass>
     */
    public static function rows(DatabaseInterface $db, QueryInterface $query): array
    {
        $rows = $db->setQuery($query)->loadObjectList();

        return is_array($rows) ? array_values(array_filter($rows, static fn(mixed $row): bool => $row instanceof \stdClass)) : [];
    }

    /**
     * An administrator model of a core component that can save records, or null. bootComponent() promises a component,
     * not one that has models, and the factory promises a model, not one that saves.
     */
    public static function model(string $component, string $name): ?AdminModel
    {
        $app = Factory::getApplication();
        $booted = $app instanceof CMSApplication ? $app->bootComponent($component) : null;
        $model = $booted instanceof MVCFactoryServiceInterface
            ? $booted->getMVCFactory()->createModel($name, 'Administrator', ['ignore_request' => true])
            : null;

        return $model instanceof AdminModel ? $model : null;
    }

    /**
     * Why a save failed. Joomla 5.4 and 6 tell it only through getError(), which Joomla 7 removes: this is the one
     * place that calls it (see phpstan.neon).
     */
    public static function error(AdminModel $model): string
    {
        return (string) $model->getError();
    }

    /** Empties one of Joomla's cache groups. The container declares no type for the factory either. */
    public static function cleanCache(string $group): void
    {
        $factory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);
        $factory instanceof CacheControllerFactoryInterface || throw new \UnexpectedValueException('Joomla has no cache factory');
        $factory->createCacheController('callback', ['defaultgroup' => $group])->clean($group);
    }
}
