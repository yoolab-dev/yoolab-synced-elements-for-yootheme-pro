<?php

declare(strict_types=1);

namespace SyncedElements\Joomla;

use SyncedElements\Typed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Component\Content\Administrator\Model\ArticleModel;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use SyncedElements\BlockStore;
use SyncedElements\LayoutJson;

/**
 * Blocks on Joomla: one unpublished article per block, in the plugin's own category.
 *
 * Unpublished on purpose. An article that is only restricted by access level still shows its title
 * and text to visitors when "Show Unauthorised Links" is on (spike J0); an unpublished one shows
 * nowhere, and YOOtheme's builder opens and saves it all the same.
 */
final class JoomlaBlockStore implements BlockStore
{
    public const UNPUBLISHED = 0;

    public const PUBLISHED = 1;

    public const TRASHED = -2;

    /** Published by mistake, a block keeps working (and the library screen warns). */
    private const USABLE = [self::UNPUBLISHED, self::PUBLISHED];

    /** Site template style YOOtheme Pro runs on; false until looked up. */
    private int|false|null $style = false;

    public function __construct(private readonly BlockCategory $category) {}

    public function layout(int $id): ?string
    {
        $article = $this->find($id);

        // Any other article is refused: an instance must never pull a draft, a restricted article
        // or a trashed block into a public page.
        return $article !== null && in_array($article['state'], self::USABLE, true) ? LayoutJson::fromContent($article['content']) : null;
    }

    public function all(): array
    {
        $usable = array_filter($this->articles(), static fn(array $a): bool => in_array($a['state'], self::USABLE, true));

        return array_values(array_map(static fn(array $a): array => ['id' => $a['id'], 'title' => $a['title']], $usable));
    }

    public function editUrl(int $id, string $return = ''): ?string
    {
        $article = $this->find($id);
        $user = Factory::getApplication()->getIdentity();
        if ($article === null || $article['state'] === self::TRASHED || $user === null || !self::mayEdit($user, $id, $article['created_by'])) {
            return null;
        }

        $app = Factory::getApplication();
        if ($return === '' && $app instanceof CMSApplication && $app->isClient('site')) {
            // By default, closing the block goes back to the builder of the page being previewed.
            $return = $this->customizer(Uri::getInstance()->toString(['path', 'query'])) ?? '';
        }

        return $this->customizer(Route::link('site', RouteHelper::getArticleRoute($id, $article['catid']), false), $return);
    }

    /** Creates a block holding a layout; returns its id, or 0 on failure (logged). */
    public function create(string $title, object $layout): int
    {
        $json = json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json !== false ? $this->insert($title, '', "<!-- {$json} -->") : 0;
    }

    /** Copy of a block (title + " (copy)"); 0 when the source is not a block or on failure. */
    public function duplicate(int $id): int
    {
        $article = $this->find($id);
        $user = Factory::getApplication()->getIdentity();
        if ($article === null || $article['state'] === self::TRASHED || $user === null || !self::mayEdit($user, $id, $article['created_by'])) {
            return 0;
        }

        return $this->insert($article['title'] . ' (copy)', $article['introtext'], $article['content']);
    }

    /** Moves a block to the trash (Joomla checks `core.edit.state`); it can be restored from Content → Articles. */
    public function trash(int $id): bool
    {
        $article = $this->find($id);
        $model = $article !== null && $article['state'] !== self::TRASHED ? self::model() : null;
        if ($model === null) {
            return false;
        }

        $ids = [$id];
        try {
            return $model->publish($ids, self::TRASHED) && $ids !== [];
        } catch (\Exception $e) {
            // With workflows on, Joomla allows a state change only through a workflow transition.
            error_log("event=syncel.trash_refused level=WARN block={$id} reason=" . json_encode($e->getMessage()));

            return false;
        }
    }

    /** @return array{id: int, title: string, state: int, catid: int, created_by: int, modified: string, introtext: string, content: string}|null */
    public function find(int $id): ?array
    {
        return $id > 0 ? ($this->query($id)[0] ?? null) : null;
    }

    /** @return list<array{id: int, title: string, state: int, catid: int, created_by: int, modified: string, introtext: string, content: string}> every block that is not trashed, by title */
    public function articles(): array
    {
        return array_values(array_filter($this->query(), static fn(array $a): bool => $a['state'] !== self::TRASHED));
    }

    /** @return list<array{id: int, title: string, state: int, catid: int, created_by: int, modified: string, introtext: string, content: string}> */
    private function query(?int $id = null): array
    {
        $category = $this->category->id();
        if ($category === 0) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'state', 'catid', 'created_by', 'modified', 'introtext', 'fulltext']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('catid') . ' = :catid')
            ->order($db->quoteName('title'))
            ->bind(':catid', $category, ParameterType::INTEGER);
        if ($id !== null) {
            $query->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        }

        return array_map(static fn(\stdClass $r): array => [
            'id' => Typed::int($r->id),
            'title' => Typed::string($r->title),
            'state' => Typed::int($r->state),
            'catid' => Typed::int($r->catid),
            'created_by' => Typed::int($r->created_by),
            'modified' => Typed::string($r->modified),
            'introtext' => Typed::string($r->introtext),
            'content' => Typed::string($r->fulltext),
        ], $db->setQuery($query)->loadObjectList());
    }

    private function insert(string $title, string $introtext, string $fulltext): int
    {
        $category = $this->category->ensure();
        $model = $category > 0 ? self::model() : null;
        if ($model === null) {
            return 0;
        }

        $saved = $model->save([
            'id' => 0,
            'title' => mb_substr($title, 0, 255),
            // Never public, and unique: Joomla refuses two articles with one alias in a category.
            'alias' => 'syncel-' . bin2hex(random_bytes(8)),
            'introtext' => $introtext,
            'fulltext' => $fulltext,
            'catid' => $category,
            'state' => self::UNPUBLISHED,
            'access' => $this->category->access(),
            'featured' => 0,
            'language' => '*',
            'attribs' => [],
            'metadata' => [],
            'images' => [],
            'urls' => [],
        ]);
        $id = $saved ? Typed::int($model->getState('article.id')) : 0;
        if ($id === 0) {
            error_log('event=syncel.block_create_failed level=ERROR reason=' . json_encode((string) $model->getError()));
        }

        return $id;
    }

    /** Same rights as YOOtheme's own page save, plus the customizer's. */
    private static function mayEdit(User $user, int $id, int $owner): bool
    {
        $asset = "com_content.article.{$id}";

        return $user->authorise('core.edit', 'com_templates')
            && ($user->authorise('core.edit', $asset) || ($user->authorise('core.edit.own', $asset) && $user->id === $owner));
    }

    private static function model(): ?ArticleModel
    {
        $app = Factory::getApplication();
        $model = $app instanceof CMSApplication
            ? $app->bootComponent('com_content')->getMVCFactory()->createModel('Article', 'Administrator', ['ignore_request' => true])
            : null;

        return $model instanceof ArticleModel ? $model : null;
    }

    /** Customizer URL showing a page of the site in the builder; null when no style runs YOOtheme Pro. */
    private function customizer(string $site, string $return = ''): ?string
    {
        if ($this->style === false) {
            $this->style = self::style();
        }
        if ($this->style === null) {
            return null;
        }

        return Uri::root(true) . '/administrator/index.php?' . http_build_query([
            'option' => 'com_ajax',
            'p' => 'customizer',
            'templateStyle' => $this->style,
            'format' => 'html',
            'site' => '/' . ltrim($site, '/'),
            'section' => 'builder',
        ] + ($return !== '' ? ['return' => $return] : []));
    }

    /** The default site style first, like YOOtheme's own article button. */
    private static function style(): ?int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()->select($db->quoteName(['id', 'params']))->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')->order($db->quoteName('home') . ' DESC');

        foreach ($db->setQuery($query)->loadObjectList() as $style) {
            if ((new Registry($style->params))->get('yootheme')) {
                return Typed::int($style->id);
            }
        }

        return null;
    }
}
