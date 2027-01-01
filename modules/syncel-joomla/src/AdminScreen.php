<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Menu\PreprocessMenuItemsEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Menu\AdministratorMenuItem;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use SyncedElements\Convert;
use SyncedElements\Library;
use SyncedElements\Texts;
use SyncedElements\UsageIndex;
use YOOtheme\Storage;

use function YOOtheme\app;

/**
 * Components → Synced Elements: every block with the articles, modules, templates and library
 * entries that place it. Creates a block (empty, or from an entry of YOOtheme's library), duplicates
 * one and moves one to the trash after showing where it is used.
 *
 * Served by com_ajax (a plugin has no screens of its own), which checks nothing: every check is
 * made here.
 */
final class AdminScreen
{
    private const TITLE = 'Synced Elements';

    public function __construct(private readonly JoomlaBlockStore $store) {}

    public static function url(): string
    {
        return Uri::root(true) . '/administrator/index.php?option=com_ajax&plugin=syncel&group=system&format=html';
    }

    /** What the customizer itself asks for. */
    public static function allowed(?User $user): bool
    {
        return $user !== null && $user->authorise('core.edit', 'com_templates');
    }

    /** Creating a block creates an article (and, the first time, its category). */
    public static function mayCreate(?User $user): bool
    {
        return $user !== null && self::allowed($user) && $user->authorise('core.create', 'com_content');
    }

    /** Screen HTML; a POST ends in a redirect. */
    public function handle(): string
    {
        $app = Factory::getApplication();
        if (!$app instanceof CMSApplication || !$app->isClient('administrator') || !self::allowed($app->getIdentity())) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        // Language files ship in the plugin's own folder; a site override still wins.
        $app->getLanguage()?->load('plg_system_syncel', dirname(__DIR__, 3));

        if (strtoupper($app->getInput()->getMethod()) === 'POST') {
            if (!Session::checkToken()) {
                throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
            }
            $app->redirect($this->post($app));
        }

        ToolbarHelper::title(self::TITLE, 'copy');
        $confirm = $this->store->find($app->getInput()->getInt('syncel_trash', 0));

        return '<div class="card"><div class="card-body">'
            . ($confirm !== null && $confirm['state'] !== JoomlaBlockStore::TRASHED ? $this->renderTrash($confirm) : $this->renderList($app))
            . '</div></div>';
    }

    /**
     * Admin sidebar: an entry under Components. Static, called by the plugin: YOOtheme does not
     * start on ordinary admin pages.
     */
    public static function menu(PreprocessMenuItemsEvent $event): void
    {
        $app = Factory::getApplication();
        if ($event->getContext() !== 'com_menus.administrator.module' || !$app instanceof CMSApplication
            || !$app->isClient('administrator') || !self::allowed($app->getIdentity())) {
            return;
        }
        foreach ($event->getItems() as $item) {
            $parent = $item->getParent();
            // The Components level is the only one filled automatically ("container").
            if ($parent instanceof AdministratorMenuItem && $parent->type === 'container') {
                // Added to the tree, not to the event's list: the menu would check com_ajax's
                // permissions; allowed() decided already.
                $parent->addChild(new AdministratorMenuItem([
                    'title' => self::TITLE, 'text' => self::TITLE, 'type' => 'url', 'link' => self::url(),
                    'element' => '', 'class' => '', 'icon' => '', 'scope' => 'default',
                ]));

                return;
            }
        }
    }

    /** @return string URL to go to */
    private function post(CMSApplication $app): string
    {
        $input = $app->getInput();
        $id = $input->getInt('syncel_block', 0);

        switch ($input->getCmd('syncel_action', '')) {
            case 'new':
                $title = Convert::title($input->getString('syncel_title', ''));

                return $this->created($app, self::mayCreate($app->getIdentity())
                    ? $this->store->create($title, (object) ['type' => 'layout', 'children' => []]) : 0);
            case 'import':
                return $this->created($app, self::mayCreate($app->getIdentity()) ? $this->import($input->getString('syncel_entry', '')) : 0);
            case 'duplicate':
                return $this->back($app, self::mayCreate($app->getIdentity()) && $this->store->duplicate($id) > 0 ? 'DUPLICATED' : 'FAILED');
            case 'trash':
                return $this->back($app, $this->store->trash($id) ? 'TRASHED' : 'TRASH_FAILED');
        }

        return $this->back($app, 'FAILED');
    }

    /** Opens a new block in the builder (closing it comes back here), or reports a failure. */
    private function created(CMSApplication $app, int $id): string
    {
        $edit = $id > 0 ? $this->store->editUrl($id, self::url()) : null;

        return $edit ?? $this->back($app, $id > 0 ? 'NO_STYLE' : 'FAILED');
    }

    private function back(CMSApplication $app, string $notice): string
    {
        $app->enqueueMessage(self::t($notice), in_array($notice, ['FAILED', 'TRASH_FAILED', 'NO_STYLE'], true) ? 'error' : 'message');

        return self::url();
    }

    private function import(string $key): int
    {
        $library = $this->storage()['library'];
        $node = is_array($library) && $key !== '' ? ($library[$key] ?? null) : null;
        $layout = Library::toLayout($node);
        if ($layout === null) {
            return 0;
        }

        return $this->store->create(Convert::title(array_column(Library::entries([$key => $node]), 'name')[0] ?? ''), $layout);
    }

    private function renderList(CMSApplication $app): string
    {
        $create = self::mayCreate($app->getIdentity());
        $storage = $this->storage();
        $elsewhere = UsageIndex::inStorage($storage['templates'], $storage['library'], app(Texts::class));
        $placements = new Placements();
        $blocks = $this->store->articles();
        $published = false;

        $rows = '';
        foreach ($blocks as $block) {
            $uses = $this->uses($block['id'], $placements, $elsewhere, UsageIndex::SHOWN);
            $edit = $this->store->editUrl($block['id'], self::url());
            $published = $published || $block['state'] === JoomlaBlockStore::PUBLISHED;
            $status = match ($block['state']) {
                JoomlaBlockStore::UNPUBLISHED => '',
                JoomlaBlockStore::PUBLISHED => ' <span class="badge bg-warning text-dark">' . self::e(self::t('STATUS_PUBLISHED')) . '</span>',
                default => ' <span class="badge bg-secondary">' . self::e(self::t('STATUS_OFF')) . '</span>',
            };
            $rows .= '<tr><th scope="row">' . self::e($block['title']) . ' <small class="text-muted">#' . $block['id'] . '</small>' . $status . '</th>'
                . '<td>' . ($uses !== [] ? implode(', ', $uses) : '—') . '</td>'
                . '<td class="text-end text-nowrap">'
                . ($edit !== null ? '<a class="btn btn-sm btn-primary" href="' . self::e($edit) . '">' . self::e(self::t('EDIT')) . '</a> ' : '')
                . ($create && $edit !== null ? $this->button('duplicate', 'DUPLICATE', $block['id'], 'btn btn-sm btn-secondary') . ' ' : '')
                . '<a class="btn btn-sm btn-outline-danger" href="' . self::e(self::url() . '&syncel_trash=' . $block['id']) . '">' . self::e(self::t('TRASH')) . '…</a>'
                . '</td></tr>';
        }

        $html = '<p>' . self::e(self::t('INTRO')) . '</p>'
            . ($published ? '<div class="alert alert-warning">' . self::e(self::t('PUBLISHED_WARNING')) . '</div>' : '')
            . ($blocks === []
                ? '<p><em>' . self::e(self::t('NONE')) . '</em></p>'
                : '<table class="table"><thead><tr><th scope="col">' . self::e(self::t('COL_BLOCK')) . '</th><th scope="col">' . self::e(self::t('COL_USED'))
                    . '</th><th scope="col"><span class="visually-hidden">' . self::e(self::t('COL_ACTIONS')) . '</span></th></tr></thead><tbody>' . $rows . '</tbody></table>');
        if (!$create) {
            return $html;
        }

        $html .= '<h2 class="h4 mt-4">' . self::e(self::t('NEW')) . '</h2>'
            . '<form method="post" action="' . self::e(self::url()) . '" class="d-flex gap-2 align-items-center">' . self::token('new')
            . '<label for="syncel-title">' . self::e(self::t('NAME')) . '</label>'
            . '<input id="syncel-title" type="text" name="syncel_title" maxlength="' . Convert::MAX_TITLE . '" class="form-control w-auto" required>'
            . '<button type="submit" class="btn btn-primary">' . self::e(self::t('CREATE')) . '</button></form>'
            . '<h2 class="h4 mt-4">' . self::e(self::t('LIBRARY')) . '</h2>';

        $entries = Library::entries($storage['library']);
        if ($entries === []) {
            return $html . '<p>' . self::e(self::t('LIBRARY_EMPTY')) . '</p>';
        }
        $options = implode('', array_map(static fn(array $entry): string => '<option value="' . self::e($entry['id']) . '">' . self::e("{$entry['name']} ({$entry['type']})") . '</option>', $entries));

        return $html . '<p>' . self::e(self::t('LIBRARY_INTRO')) . '</p>'
            . '<form method="post" action="' . self::e(self::url()) . '" class="d-flex gap-2 align-items-center">' . self::token('import')
            . '<label for="syncel-entry">' . self::e(self::t('LIBRARY_ENTRY')) . '</label>'
            . '<select id="syncel-entry" name="syncel_entry" class="form-select w-auto">' . $options . '</select>'
            . '<button type="submit" class="btn btn-secondary">' . self::e(self::t('IMPORT')) . '</button></form>';
    }

    /** @param array{id: int, title: string} $block */
    private function renderTrash(array $block): string
    {
        $storage = $this->storage();
        $uses = $this->uses($block['id'], new Placements(), UsageIndex::inStorage($storage['templates'], $storage['library'], app(Texts::class)), UsageIndex::SHOWN_BEFORE_TRASH);

        return '<h2 class="h4">' . self::e(sprintf(self::t('TRASH_QUESTION'), $block['title'])) . '</h2><p>'
            . self::e(self::t($uses === [] ? 'TRASH_UNUSED' : 'TRASH_USED')) . '</p>'
            . ($uses !== [] ? '<ul><li>' . implode('</li><li>', $uses) . '</li></ul>' : '')
            . $this->button('trash', 'TRASH', $block['id'], 'btn btn-danger')
            . ' <a class="btn btn-secondary" href="' . self::e(self::url()) . '">' . self::e(Text::_('JCANCEL')) . '</a>';
    }

    /**
     * Escaped HTML labels of the places using a block: the first ones by title, every template and library entry, and how
     * many are left.
     *
     * @param array<int, list<string>> $elsewhere templates and library entries per block
     * @return list<string>
     */
    private function uses(int $id, Placements $placements, array $elsewhere, int $limit): array
    {
        $placed = $placements->of($id);
        $admin = Uri::root(true) . '/administrator/index.php?option=';
        $uses = array_map(static function (array $use) use ($admin): string {
            $url = $admin . ($use['kind'] === 'article' ? 'com_content&task=article.edit&id=' : 'com_modules&task=module.edit&id=') . $use['id'];
            $label = $use['kind'] === 'article' ? $use['title'] : sprintf(self::t('MODULE'), $use['title']);

            return '<a href="' . self::e($url) . '">' . self::e($label) . '</a>';
        }, array_slice($placed, 0, $limit));
        $left = count($placed) - count($uses);

        return [
            ...$uses,
            ...array_map(self::e(...), $elsewhere[$id] ?? []),
            ...($left > 0 ? [self::e(sprintf(self::t('MORE'), number_format($left, 0, Text::_('DECIMALS_SEPARATOR'), Text::_('THOUSANDS_SEPARATOR'))))] : []),
        ];
    }

    /** @return array{templates: mixed, library: mixed} YOOtheme's storage, read-only */
    private function storage(): array
    {
        $storage = app(Storage::class);

        return ['templates' => $storage->get('templates', []), 'library' => $storage->get('library', [])];
    }

    private function button(string $action, string $label, int $id, string $class): string
    {
        return '<form method="post" action="' . self::e(self::url()) . '" class="d-inline">' . self::token($action)
            . '<input type="hidden" name="syncel_block" value="' . $id . '">'
            . '<button type="submit" class="' . $class . '">' . self::e(self::t($label)) . '</button></form>';
    }

    private static function token(string $action): string
    {
        return '<input type="hidden" name="' . self::e(Session::getFormToken()) . '" value="1"><input type="hidden" name="syncel_action" value="' . $action . '">';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /** Text of `language/en-GB/plg_system_syncel.ini`. */
    private static function t(string $key): string
    {
        return Text::_('PLG_SYSTEM_SYNCEL_' . $key);
    }
}
