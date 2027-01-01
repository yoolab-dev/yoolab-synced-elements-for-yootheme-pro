<?php

declare(strict_types=1);

defined('_JEXEC') || define('_JEXEC', 1); // the installer script ends the request without it

require_once __DIR__ . '/../Support/joomla-doubles.php';

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\DatabaseInterface;
use SyncedElements\Joomla\BlockCategory;
use SyncedElements\Joomla\JoomlaBlockStore;
use SyncedElements\Joomla\Placements;
use SyncedElements\Joomla\Platform;
use SyncedElements\Tests\BareDatabase;
use SyncedElements\Tests\ComponentWithModels;
use SyncedElements\Tests\FakeCacheFactory;
use SyncedElements\Tests\FakeContainer;
use SyncedElements\Tests\FakeDriver;
use SyncedElements\Tests\FakeQuery;

/**
 * A Joomla site for one test: what the container hands out and the application of the request.
 *
 * @param array<string, object> $components
 */
function joomlaSite(mixed $database, mixed $cache = null, array $components = [], mixed $app = null): mixed
{
    $GLOBALS['joomla_test'] = [
        'container' => new FakeContainer([DatabaseInterface::class => $database, CacheControllerFactoryInterface::class => $cache]),
        'app' => $app ?? new CMSApplication($components),
    ];

    return $database;
}

/** A row of #__content as the database gives it: every value a string. */
function blockRow(int $id, string $title, int $state, string $fulltext = '<!-- {"type":"layout"} -->'): stdClass
{
    return (object) ['id' => (string) $id, 'title' => $title, 'state' => (string) $state, 'catid' => '5', 'created_by' => '42',
        'modified' => '2026-12-31 10:00:00', 'introtext' => '', 'fulltext' => $fulltext];
}

/** A site whose plugin params name category 5, with these blocks in it. */
function siteWithBlocks(stdClass ...$rows): FakeDriver
{
    $db = joomlaSite(new FakeDriver());
    $db->tables = ['`#__extensions`' => '{"category":5}', '`#__content`' => array_values($rows)];

    return $db;
}

const SYNCEL_ROW = ["`type` = 'plugin'", "`folder` = 'system'", "`element` = 'syncel'"];

describe('the database', function () {
    it('is the one Joomla hands out', function () {
        $db = joomlaSite(new FakeDriver());
        expect(Platform::db())->toBe($db);
    });

    it('is refused when Joomla hands out anything else', function (mixed $other) {
        joomlaSite($other);
        expect(fn() => Platform::db())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
    })->with(['nothing' => [null], 'another object' => [new stdClass()], 'a name' => ['db']]);

    it('makes a new query the way the site\'s Joomla line knows', function () {
        expect(Platform::query(new FakeDriver()))->toBeInstanceOf(FakeQuery::class)->madeBy->toBe('createQuery'); // every driver, 5.4 and 6
        expect(Platform::query(new BareDatabase()))->toBeInstanceOf(FakeQuery::class)->madeBy->toBe('getQuery(true)'); // only the 5.4 interface
    });

    it('quotes one name as one string, and refuses anything else', function () {
        $db = new FakeDriver();
        expect(Platform::name($db, '#__content'))->toBe('`#__content`');
        $db->quoteNameGives = ['`a`', '`b`'];
        expect(fn() => Platform::name($db, 'catid'))->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for catid');
    });

    it('gives the rows of a query as a list, and leaves out what is no row', function () {
        $db = new FakeDriver();
        $query = Platform::query($db);
        [$one, $two] = [(object) ['id' => '1'], (object) ['id' => '2']];
        $db->rows = [4 => $one, 7 => 'no row', 9 => null, 12 => ['id' => 3], 15 => $two];

        expect(Platform::rows($db, $query))->toBe([$one, $two]);
        expect($db->queries)->toBe([$query]);
    });

    it('gives no rows when the query gave no list', function (mixed $answer) {
        $db = new FakeDriver();
        $db->rows = $answer;
        expect(Platform::rows($db, Platform::query($db)))->toBe([]);
    })->with(['a failed query' => [null], 'false' => [false], 'one object' => [new stdClass()], 'no rows' => [[]]]);
});

describe('a model', function () {
    it('comes from the administrator side of the component, without the request\'s state', function () {
        $model = new AdminModel();
        $component = new ComponentWithModels($model);
        joomlaSite(new FakeDriver(), components: ['com_content' => $component]);

        expect(Platform::model('com_content', 'Article'))->toBe($model);
        expect($component->asked)->toBe([['Article', 'Administrator', ['ignore_request' => true]]]);
        expect($GLOBALS['joomla_test']['app']->booted)->toBe(['com_content']);
    });

    it('is none when Joomla cannot give one that saves', function (mixed $app) {
        joomlaSite(new FakeDriver(), app: $app);
        expect(Platform::model('com_content', 'Article'))->toBeNull();
    })->with([
        'a request that is no site or administrator page' => [new stdClass()],
        'a component without models' => [new CMSApplication(['com_content' => new stdClass()])],
        'a component that is not installed' => [new CMSApplication()],
        'no model of that name' => [new CMSApplication(['com_content' => new ComponentWithModels(null)])],
        'a model that only reads' => [new CMSApplication(['com_content' => new ComponentWithModels(new stdClass())])],
    ]);

    it('tells why a save failed, as text', function (mixed $left, string $reason) {
        $model = new AdminModel();
        $model->error = $left;
        expect(Platform::error($model))->toBe($reason);
    })->with([
        'a reason' => ['Save failed: the alias is in use', 'Save failed: the alias is in use'],
        'no reason left' => [false, ''],
    ]);
});

describe('a cache group', function () {
    it('is emptied through Joomla\'s cache factory', function () {
        $cache = new FakeCacheFactory();
        joomlaSite(new FakeDriver(), $cache);

        Platform::cleanCache('com_modules');

        expect($cache->cleaned)->toBe([['callback', ['defaultgroup' => 'com_modules'], 'com_modules']]);
    });

    it('is refused when Joomla hands out no cache factory', function (mixed $other) {
        joomlaSite(new FakeDriver(), $other);
        expect(fn() => Platform::cleanCache('page'))->toThrow(UnexpectedValueException::class, 'Joomla has no cache factory');
    })->with(['nothing' => [null], 'another object' => [new stdClass()]]);
});

describe('blocks on Joomla', function () {
    it('are the articles of the plugin\'s own category, read with bound values', function () {
        $db = siteWithBlocks(blockRow(8, 'Footer', JoomlaBlockStore::UNPUBLISHED, '<!-- {"type":"layout","children":[]} -->'));
        $store = new JoomlaBlockStore(new BlockCategory());

        expect($store->find(8))->toBe(['id' => 8, 'title' => 'Footer', 'state' => 0, 'catid' => 5, 'created_by' => 42,
            'modified' => '2026-12-31 10:00:00', 'introtext' => '', 'content' => '<!-- {"type":"layout","children":[]} -->']);

        [$params, $content] = $db->queries;
        expect($params->parts)->toBe([['select', '`params`'], ['from', '`#__extensions`'], ['where', SYNCEL_ROW]]);
        expect($content->parts)->toBe([
            ['select', ['`id`', '`title`', '`state`', '`catid`', '`created_by`', '`modified`', '`introtext`', '`fulltext`']],
            ['from', '`#__content`'],
            ['where', '`catid` = :catid'],
            ['order', '`title`'],
            ['where', '`id` = :id'],
        ]);
        expect($content->bound)->toBe([':catid' => 5, ':id' => 8]);
    });

    it('give their layout only while unpublished or published', function (int $state, ?string $layout) {
        siteWithBlocks(blockRow(8, 'Footer', $state));
        expect((new JoomlaBlockStore(new BlockCategory()))->layout(8))->toBe($layout);
    })->with([
        'unpublished, the normal state' => [JoomlaBlockStore::UNPUBLISHED, '{"type":"layout"}'],
        'published by mistake' => [JoomlaBlockStore::PUBLISHED, '{"type":"layout"}'],
        'trashed' => [JoomlaBlockStore::TRASHED, null],
        'archived' => [2, null],
    ]);

    it('are none before the first block: no category, no query for articles', function () {
        $db = joomlaSite(new FakeDriver());
        $db->tables = ['`#__extensions`' => '{}', '`#__content`' => [blockRow(8, 'An article of the site', 1)]];
        $store = new JoomlaBlockStore(new BlockCategory());

        expect($store->find(8))->toBeNull()->and($store->layout(8))->toBeNull()->and($store->all())->toBe([]);
        expect(array_map(static fn(FakeQuery $query): string => $query->table(), $db->queries))->toBe(['`#__extensions`']);
    });

    it('never ask the database for an id that is no id', function () {
        $db = siteWithBlocks(blockRow(8, 'Footer', 0));
        $store = new JoomlaBlockStore(new BlockCategory());

        expect($store->find(0))->toBeNull()->and($store->find(-8))->toBeNull();
        expect($db->queries)->toBe([]);
    });

    it('are listed without the trashed ones, and offered to the builder only while usable', function () {
        siteWithBlocks(blockRow(3, 'Archived', 2), blockRow(8, 'Footer', 0), blockRow(9, 'Header', 1), blockRow(11, 'Old', JoomlaBlockStore::TRASHED));
        $store = new JoomlaBlockStore(new BlockCategory());

        expect(array_column($store->articles(), 'id'))->toBe([3, 8, 9]);
        expect($store->all())->toBe([['id' => 8, 'title' => 'Footer'], ['id' => 9, 'title' => 'Header']]);
    });

    it('get the access level "Special", or "Public" on a site that deleted it', function (mixed $count, int $level) {
        $db = joomlaSite(new FakeDriver());
        $db->result = $count;

        expect((new BlockCategory())->access())->toBe($level);
        expect($db->queries[0]->parts)->toBe([['select', 'COUNT(*)'], ['from', '`#__viewlevels`'], ['where', '`id` = :id']]);
        expect($db->queries[0]->bound)->toBe([':id' => 3]);
    })->with(['the level exists' => ['1', 3], 'the level is gone' => ['0', 1], 'a failed query' => [null, 1]]);
});

describe('the places of a block', function () {
    it('are the articles and builder modules that are not trashed, by block', function () {
        $article = '<!-- {"type":"layout","children":[{"type":"syncel_block","props":{"block":8}},{"type":"syncel_block","props":{"block":9}}]} -->';
        $module = '{"type":"layout","children":[{"type":"syncel_block","props":{"block":8}}]}';
        $db = joomlaSite(new FakeDriver());
        $db->tables = [
            '`#__content`' => [(object) ['id' => '21', 'title' => 'Home', 'layout' => $article]],
            '`#__modules`' => [(object) ['id' => '4', 'title' => 'Top', 'layout' => $module], (object) ['id' => '5', 'title' => 'Plain', 'layout' => '<p>"type":"syncel_block"</p>']],
        ];
        $placements = new Placements();

        expect($placements->of(8))->toBe([['kind' => 'article', 'id' => 21, 'title' => 'Home'], ['kind' => 'module', 'id' => 4, 'title' => 'Top']]);
        expect($placements->of(9))->toBe([['kind' => 'article', 'id' => 21, 'title' => 'Home']]);
        expect($placements->of(10))->toBe([])->and($placements->articles(8))->toBe([21]);

        expect($db->queries)->toHaveCount(4); // the names and the layouts, each once, whatever is asked
        expect($db->queries[0]->parts)->toBe([
            ['select', ['`id`', '`title`']],
            ['from', '`#__content`'],
            ['where', '`fulltext` LIKE \'%"type":"syncel_block"%\''],
            ['where', '`state` <> -2'],
            ['order', '`title`'],
        ]);
        expect($db->queries[1]->parts)->toBe([['select', ['`id`', '`fulltext` AS `layout`']], ['from', '`#__content`'], ['whereIn', '`id`', [21]]]);
        expect($db->queries[3]->parts)->toBe([['select', ['`id`', '`content` AS `layout`']], ['from', '`#__modules`'], ['whereIn', '`id`', [4, 5]]]);
        expect($db->queries[2]->parts)->toBe([
            ['select', ['`id`', '`title`']],
            ['from', '`#__modules`'],
            ['where', '`content` LIKE \'%"type":"syncel_block"%\''],
            ['where', '`published` <> -2'],
            ['order', '`title`'],
        ]);
    });

    it('keep the order of the names while the layouts are read 50 at a time', function () {
        $db = joomlaSite(new FakeDriver());
        $layout = '<!-- {"type":"layout","children":[{"type":"syncel_block","props":{"block":8}}]} -->';
        $names = array_map(static fn(int $id): object => (object) ['id' => (string) $id, 'title' => "Page {$id}", 'layout' => $layout], range(200, 80)); // the database's order is not the ids'
        $db->tables = ['`#__content`' => static function (FakeQuery $query) use ($names): array {
            $chunk = array_column(array_filter($query->parts, static fn(array $part): bool => $part[0] === 'whereIn'), 2)[0] ?? null;

            return $chunk === null ? $names : array_reverse(array_values(array_filter($names, static fn(object $row): bool => in_array((int) $row->id, $chunk, true))));
        }, '`#__modules`' => []];

        expect((new Placements())->articles(8))->toBe(range(200, 80));
        expect(array_map(static fn(FakeQuery $query): int => count($query->parts[2][2] ?? []), $db->queries))->toBe([0, 50, 50, 21, 0]);
    });

    it('leave out an article that was deleted in between', function () {
        $db = joomlaSite(new FakeDriver());
        $db->tables = ['`#__content`' => static fn(FakeQuery $query): array => $query->parts[2][0] === 'whereIn' ? [] : [(object) ['id' => '21', 'title' => 'Gone']], '`#__modules`' => []];
        expect((new Placements())->of(8))->toBe([]);
    });

    it('are none when the database gives no rows', function () {
        joomlaSite(new FakeDriver())->rows = null;
        expect((new Placements())->of(8))->toBe([]);
    });
});

describe('a new installation', function () {
    beforeEach(function () {
        $this->script = require dirname(__DIR__, 2) . '/build/joomla/script.php';
    });

    it('finds the category of the blocks kept from before and remembers it', function (FakeDriver|BareDatabase $database, string $madeBy) {
        $db = joomlaSite($database);
        $db->result = '7';

        expect($this->script->postflight('install', new InstallerAdapter()))->toBeTrue();

        [$find, $remember] = $db->queries;
        expect($find->parts)->toBe([
            ['select', 'MIN(`id`)'],
            ['from', '`#__categories`'],
            ['where', "`extension` = 'com_content'"],
            ['where', "`note` = 'Yoolab Synced Elements for YOOtheme Pro'"],
        ]);
        expect($remember->parts)->toBe([
            ['update', '`#__extensions`'],
            ['set', '`params` = \'{"category":7}\''],
            ['where', "`type` = 'plugin'"],
            ['where', "`folder` = 'system'"],
            ['where', "`element` = 'syncel'"],
        ]);
        expect([$find->madeBy, $remember->madeBy])->toBe([$madeBy, $madeBy]);
        expect($db->executed)->toBe(1);
        expect(BlockCategory::NOTE)->toBe('Yoolab Synced Elements for YOOtheme Pro'); // the script cannot load the class: the two must agree
    })->with([
        'a driver, as every real site has' => [new FakeDriver(), 'createQuery'],
        'only the Joomla 5.4 interface' => [new BareDatabase(), 'getQuery(true)'],
    ]);

    it('writes nothing when no category is kept', function (mixed $found) {
        $db = joomlaSite(new FakeDriver());
        $db->result = $found;

        expect($this->script->postflight('install', new InstallerAdapter()))->toBeTrue();
        expect($db->queries)->toHaveCount(1)->and($db->executed)->toBe(0);
    })->with(['none' => [null], 'zero' => ['0'], 'no number' => ['abc']]);

    it('asks nothing on an update or an uninstall', function (string $type) {
        $db = joomlaSite(new FakeDriver());

        expect($this->script->postflight($type, new InstallerAdapter()))->toBeTrue();
        expect($db->queries)->toBe([]);
    })->with(['update', 'uninstall']);

    it('finishes when Joomla hands out no database', function () {
        joomlaSite(null);
        expect($this->script->postflight('install', new InstallerAdapter()))->toBeTrue();
    });

    it('refuses a quoted name that is no string', function () {
        $db = joomlaSite(new FakeDriver());
        $db->quoteNameGives = ['`a`'];
        expect(fn() => $this->script->postflight('install', new InstallerAdapter()))->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for id');
    });
});
