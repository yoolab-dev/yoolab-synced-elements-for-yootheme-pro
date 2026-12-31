<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\Syncel\Extension;

defined('_JEXEC') or exit;

use SyncedElements\Typed;
use Joomla\CMS\Event\Menu\PreprocessMenuItemsEvent;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use SyncedElements\Guard;
use SyncedElements\Joomla\AdminScreen;
use SyncedElements\Joomla\BlockCategory;
use SyncedElements\Joomla\CachePurger;
use SyncedElements\Joomla\JoomlaBlockStore;
use SyncedElements\ThemeVersion;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class Syncel extends CMSPlugin implements SubscriberInterface
{
    /** YOOtheme Pro is installed and at least ThemeVersion::MINIMUM. */
    private bool $supported = false;

    /** YOOtheme Pro version the plugin refused to run on (administrator requests only). */
    private ?string $refused = null;

    /** @return array<string, string|array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots on this event at Priority::HIGH. The dispatcher sorts listeners by
            // priority, so this runs after it whatever the plugin order in the admin.
            'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
            'onBeforeRender' => 'onBeforeRender',
            // Subscribed here and not in the module's bootstrap: YOOtheme does not start on every
            // administrator page, and com_ajax inspects the listener's method.
            'onAjaxSyncel' => 'onAjaxSyncel',
            'onPreprocessMenuItems' => 'onPreprocessMenuItems',
            'onContentAfterSave' => 'onContentAfterSave',
            'onContentChangeState' => 'onContentChangeState',
        ];
    }

    public function onAfterInitialise(): void
    {
        Guard::run('boot', $this->boot(...));
    }

    private function boot(): void
    {
        $app = $this->getApplication();
        // Not app(Config)->get('theme.version'): YOOtheme fills it later in the request.
        $manifest = JPATH_ROOT . '/templates/yootheme/templateDetails.xml';
        if ($app === null || !is_file($manifest)) {
            return; // YOOtheme Pro is not installed: stay inert.
        }

        $version = ThemeVersion::fromManifest(file_get_contents($manifest));
        if (!ThemeVersion::supported($version)) {
            // Administrator requests only, so the front end of an outdated site does not flood the log.
            if ($app->isClient('administrator')) {
                error_log(ThemeVersion::logLine($version));
                $this->refused = $version ?? '';
            }

            return;
        }

        if (class_exists(Application::class, false)) {
            Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        }
        $this->supported = true;
    }

    /** Tells whoever can update extensions why the plugin is off; never on the login screen. */
    public function onBeforeRender(): void
    {
        $app = $this->getApplication();
        if ($this->refused === null || $app === null || $app->getIdentity()?->authorise('core.manage', 'com_installer') !== true) {
            return;
        }

        $app->getLanguage()->load('plg_system_syncel', dirname(__DIR__, 2));
        // Messages are printed as HTML; the version comes from a file on disk, escape it anyway.
        $app->enqueueMessage(Text::sprintf(
            'PLG_SYSTEM_SYNCEL_UNSUPPORTED_YOOTHEME',
            htmlspecialchars($this->refused !== '' ? $this->refused : '?', ENT_QUOTES, 'UTF-8'),
            ThemeVersion::MINIMUM,
        ), 'warning');
    }

    public function onAjaxSyncel(AjaxEvent $event): void
    {
        // com_ajax checks neither permissions nor tokens: AdminScreen does.
        if ($this->supported && class_exists(Application::class, false)) {
            $event->addResult(\YOOtheme\app(AdminScreen::class)->handle());
        }
    }

    public function onPreprocessMenuItems(PreprocessMenuItemsEvent $event): void
    {
        if ($this->supported) {
            Guard::run('menu', static fn() => AdminScreen::menu($event));
        }
    }

    public function onContentAfterSave(AfterSaveEvent $event): void
    {
        if (in_array($event->getContext(), ['com_content.article', 'com_content.form'], true)) {
            $this->changed([Typed::int($event->getItem()->id ?? 0)]);
        }
    }

    public function onContentChangeState(AfterChangeStateEvent $event): void
    {
        if ($event->getContext() === 'com_content.article') {
            $this->changed(array_map(Typed::int(...), array_values($event->getPks())));
        }
    }

    /** @param list<int> $articleIds */
    private function changed(array $articleIds): void
    {
        if ($this->supported) {
            // The article is stored already: a fault here must not look like a failed save.
            Guard::run('cache purge', static function () use ($articleIds): void {
                $category = new BlockCategory();
                (new CachePurger($category, new JoomlaBlockStore($category)))->changed($articleIds);
            });
        }
    }
}
