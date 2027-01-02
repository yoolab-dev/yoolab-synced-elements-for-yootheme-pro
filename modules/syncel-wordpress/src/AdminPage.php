<?php

declare(strict_types=1);

namespace SyncedElements\WordPress;

use SyncedElements\Typed;
use SyncedElements\Guard;
use SyncedElements\Library;
use SyncedElements\Texts;
use SyncedElements\UsageIndex;
use YOOtheme\Storage;

use function YOOtheme\app;

/**
 * Appearance → Synced Elements: every block with the pages, templates and library entries that
 * place it. Creates a block (empty, or from an entry of YOOtheme's library), duplicates one and
 * moves one to the trash after showing where it is used. Every write: `edit_theme_options` + nonce.
 */
final class AdminPage
{
    public const SLUG = 'syncel-blocks';

    private const ACTIONS = ['new', 'import', 'duplicate', 'trash', 'reindex'];

    /** HTML allowed in the "Used in" lists: links to the pages using a block. */
    private const LINK_ONLY = ['a' => ['href' => true]];

    public function __construct(private readonly WpBlockStore $store) {}

    public function register(): void
    {
        Guard::run('menu', $this->add(...));
    }

    private function add(): void
    {
        $hook = add_theme_page('Synced Elements', 'Synced Elements', 'edit_theme_options', self::SLUG, [$this, 'render']);
        if ($hook !== false) {
            add_action("load-{$hook}", [$this, 'handle']);
        }
    }

    /** Runs before the screen prints: writes, then redirects (post/redirect/get). */
    public function handle(): void
    {
        if (!current_user_can('edit_theme_options')) {
            return;
        }

        if (sanitize_text_field(Typed::string(wp_unslash($_SERVER['REQUEST_METHOD'] ?? 'GET'))) !== 'POST') {
            // Posts saved before the plugin was active: index them on the first visit.
            if (!get_option(UsageIndexer::INDEXED)) {
                UsageIndexer::backfill();
            }

            return;
        }

        $action = sanitize_key(Typed::string(wp_unslash($_POST['syncel_action'] ?? '')));
        if (!in_array($action, self::ACTIONS, true)) {
            return;
        }
        check_admin_referer("syncel_{$action}");

        switch ($action) {
            case 'new':
                $title = sanitize_text_field(Typed::string(wp_unslash($_POST['syncel_title'] ?? '')));
                $this->open($this->store->create($title !== '' ? $title : __('Untitled synced element', 'yoolab-synced-elements-for-yootheme-pro'), (object) ['type' => 'layout', 'children' => []]));

                return;
            case 'import':
                $key = sanitize_text_field(Typed::string(wp_unslash($_POST['syncel_entry'] ?? '')));
                $this->open($this->import($key));

                return;
            case 'duplicate':
                $this->back($this->store->duplicate(absint(Typed::string($_POST['syncel_block'] ?? ''))) > 0 ? 'duplicated' : 'failed');

                return;
            case 'trash':
                $post = $this->store->find(absint(Typed::string($_POST['syncel_block'] ?? '')));
                $ok = $post !== null && $post->post_type === BlockPostType::TYPE && current_user_can('delete_post', $post->ID) && wp_trash_post($post->ID) instanceof \WP_Post;
                $this->back($ok ? 'trashed' : 'failed');

                return;
            case 'reindex':
                UsageIndexer::backfill();
                $this->back('reindexed');

                return;
        }
    }

    public function render(): void
    {
        if (!current_user_can('edit_theme_options')) {
            return;
        }

        echo '<div class="wrap"><h1>Synced Elements</h1>';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which screen to show; the trash itself is a nonce-checked POST
        $confirm = absint(Typed::string($_GET['syncel_trash'] ?? ''));
        $block = $confirm > 0 ? $this->store->find($confirm) : null;
        if ($block !== null && $block->post_type === BlockPostType::TYPE && $block->post_status !== 'trash') {
            $this->renderTrash($block);
        } else {
            $this->renderList();
        }

        echo '</div>';
    }

    /** Fixed notices, picked by key from the redirect: request input is never echoed. */
    private static function notice(string $key): ?string
    {
        return match ($key) {
            'duplicated' => __('Synced element duplicated.', 'yoolab-synced-elements-for-yootheme-pro'),
            'trashed' => __('Synced element moved to the trash. Pages that placed it now show nothing there.', 'yoolab-synced-elements-for-yootheme-pro'),
            'reindexed' => __('The "Used in" index was rebuilt.', 'yoolab-synced-elements-for-yootheme-pro'),
            'failed' => __('That did not work. Nothing was changed.', 'yoolab-synced-elements-for-yootheme-pro'),
            default => null,
        };
    }

    private function renderList(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a key looked up in a fixed list of messages
        $notice = sanitize_key(Typed::string(wp_unslash($_GET['syncel_notice'] ?? '')));
        $message = self::notice($notice);
        if ($message !== null) {
            $class = $notice === 'failed' ? 'notice-error' : 'notice-success';
            echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }

        echo '<p>' . esc_html__('A synced element is designed once in the YOOtheme builder and placed on any page with the "Synced Element" element (group Yoolab). Editing it changes every place it is used.', 'yoolab-synced-elements-for-yootheme-pro') . '</p>';

        $storage = $this->storage();
        $elsewhere = UsageIndex::inStorage($storage['templates'], $storage['library'], app(Texts::class));
        $blocks = $this->store->posts();

        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Synced element', 'yoolab-synced-elements-for-yootheme-pro') . '</th><th>' . esc_html__('Status', 'yoolab-synced-elements-for-yootheme-pro')
            . '</th><th>' . esc_html__('Used in', 'yoolab-synced-elements-for-yootheme-pro') . '</th><th>' . esc_html__('Modified', 'yoolab-synced-elements-for-yootheme-pro') . '</th><th></th></tr></thead><tbody>';
        if ($blocks === []) {
            echo '<tr><td colspan="5">' . esc_html__('No synced elements yet. Create one below.', 'yoolab-synced-elements-for-yootheme-pro') . '</td></tr>';
        }
        foreach ($blocks as $post) {
            $uses = $this->uses($post->ID, $elsewhere, UsageIndex::SHOWN);
            $edit = $this->store->editUrl($post->ID, $this->url());
            echo '<tr><td><strong>' . esc_html($this->title($post)) . '</strong> <span class="description">#' . (int) $post->ID . '</span></td>'
                . '<td>' . esc_html(self::status($post->post_status)) . '</td>'
                . '<td>' . ($uses !== [] ? wp_kses(implode(', ', $uses), self::LINK_ONLY) : '—') . '</td>'
                . '<td>' . esc_html((string) $post->post_modified) . '</td><td>';
            if ($edit !== null) {
                echo '<a class="button button-primary" href="' . esc_url($edit) . '">' . esc_html__('Edit in builder', 'yoolab-synced-elements-for-yootheme-pro') . '</a> ';
            }
            $this->button('duplicate', __('Duplicate', 'yoolab-synced-elements-for-yootheme-pro'), ['syncel_block' => (string) $post->ID]);
            echo ' <a class="button button-link-delete" href="' . esc_url(add_query_arg(['page' => self::SLUG, 'syncel_trash' => $post->ID], admin_url('themes.php'))) . '">' . esc_html__('Move to trash…', 'yoolab-synced-elements-for-yootheme-pro') . '</a>';
            echo '</td></tr>';
        }
        echo '</tbody></table>';

        echo '<h2>' . esc_html__('New synced element', 'yoolab-synced-elements-for-yootheme-pro') . '</h2><form method="post" class="syncel-form">';
        wp_nonce_field('syncel_new');
        echo '<input type="hidden" name="syncel_action" value="new"><label for="syncel-title">' . esc_html__('Name', 'yoolab-synced-elements-for-yootheme-pro') . '</label> '
            . '<input type="text" id="syncel-title" name="syncel_title" class="regular-text" required> ';
        submit_button(__('Create and open in builder', 'yoolab-synced-elements-for-yootheme-pro'), 'primary', 'submit', false);
        echo '</form>';

        $entries = Library::entries($storage['library']);
        echo '<h2>' . esc_html__('From the YOOtheme library', 'yoolab-synced-elements-for-yootheme-pro') . '</h2>';
        if ($entries === []) {
            echo '<p>' . esc_html__('Your YOOtheme library is empty. In any page builder, use "Save in Library" on a section or element, then come back here.', 'yoolab-synced-elements-for-yootheme-pro') . '</p>';
        } else {
            echo '<p>' . esc_html__('Turns a saved layout or element preset into a new synced element. The library entry stays as it is.', 'yoolab-synced-elements-for-yootheme-pro') . '</p><form method="post">';
            wp_nonce_field('syncel_import');
            echo '<input type="hidden" name="syncel_action" value="import"><label for="syncel-entry">' . esc_html__('Library entry', 'yoolab-synced-elements-for-yootheme-pro') . '</label> <select id="syncel-entry" name="syncel_entry">';
            foreach ($entries as $entry) {
                echo '<option value="' . esc_attr($entry['id']) . '">' . esc_html("{$entry['name']} ({$entry['type']})") . '</option>';
            }
            echo '</select> ';
            submit_button(__('Import and open in builder', 'yoolab-synced-elements-for-yootheme-pro'), 'secondary', 'submit', false);
            echo '</form>';
        }

        echo '<h2>' . esc_html__('Maintenance', 'yoolab-synced-elements-for-yootheme-pro') . '</h2><p>' . esc_html__('Pages are indexed when they are saved. Rebuild the index after importing content or restoring a backup.', 'yoolab-synced-elements-for-yootheme-pro') . '</p>';
        $this->button('reindex', __('Rebuild "Used in" index', 'yoolab-synced-elements-for-yootheme-pro'));
    }

    private function renderTrash(\WP_Post $block): void
    {
        $storage = $this->storage();
        $uses = $this->uses($block->ID, UsageIndex::inStorage($storage['templates'], $storage['library'], app(Texts::class)), UsageIndex::SHOWN_BEFORE_TRASH);

        echo '<h2>' . esc_html(sprintf(/* translators: %s: name of the synced element */ __('Move "%s" to the trash?', 'yoolab-synced-elements-for-yootheme-pro'), $this->title($block))) . '</h2>';
        if ($uses === []) {
            echo '<p>' . esc_html__('It is not placed anywhere.', 'yoolab-synced-elements-for-yootheme-pro') . '</p>';
        } else {
            echo '<p>' . esc_html__('It is placed here. These places will show nothing until it is restored from the trash:', 'yoolab-synced-elements-for-yootheme-pro') . '</p><ul class="ul-disc"><li>'
                . wp_kses(implode('</li><li>', $uses), self::LINK_ONLY + ['li' => []]) . '</li></ul>';
        }
        $this->button('trash', __('Move to trash', 'yoolab-synced-elements-for-yootheme-pro'), ['syncel_block' => (string) $block->ID], 'button button-primary button-link-delete');
        echo ' <a class="button" href="' . esc_url($this->url()) . '">' . esc_html__('Cancel', 'yoolab-synced-elements-for-yootheme-pro') . '</a>';
    }

    /**
     * Escaped HTML labels of the places using a block: the newest posts, every template and library entry, and how many
     * posts are left.
     *
     * @param array<int, list<string>> $elsewhere templates and library entries per block
     * @return list<string>
     */
    private function uses(int $id, array $elsewhere, int $limit): array
    {
        $placed = UsageIndexer::posts($id, $limit);
        $uses = array_map(
            fn(\WP_Post $p): string => ($link = $this->link($p)) !== null
                ? '<a href="' . esc_url($link) . '">' . esc_html($this->title($p)) . '</a>'
                : esc_html($this->title($p)),
            $placed['posts'],
        );
        $left = $placed['total'] - count($placed['posts']);

        return [
            ...$uses,
            ...array_map('esc_html', $elsewhere[$id] ?? []),
            ...($left > 0 ? [esc_html(sprintf(/* translators: %s: number of pages */ __('… and %s more', 'yoolab-synced-elements-for-yootheme-pro'), number_format_i18n($left)))] : []),
        ];
    }

    /** A block has no public page (its URL is a 404): link to its builder instead. */
    private function link(\WP_Post $post): ?string
    {
        if ($post->post_type === BlockPostType::TYPE) {
            return $this->store->editUrl($post->ID, $this->url());
        }
        $link = get_permalink($post->ID);

        return $link !== false ? $link : null;
    }

    private function import(string $key): int
    {
        $library = $this->storage()['library'];
        $node = is_array($library) && $key !== '' ? ($library[$key] ?? null) : null;
        $layout = Library::toLayout($node);
        if ($layout === null) {
            return 0;
        }
        $name = array_column(Library::entries([$key => $node]), 'name')[0] ?? __('Imported synced element', 'yoolab-synced-elements-for-yootheme-pro');

        return $this->store->create($name, $layout);
    }

    /** @return array{templates: mixed, library: mixed} YOOtheme's storage, read-only */
    private function storage(): array
    {
        $storage = app(Storage::class);

        return ['templates' => $storage->get('templates', []), 'library' => $storage->get('library', [])];
    }

    /** Opens a new block in the builder (closing it comes back here), or reports a failure. */
    private function open(int $id): void
    {
        $edit = $id > 0 ? $this->store->editUrl($id, $this->url()) : null;
        if ($edit === null) {
            $this->back('failed');

            return;
        }
        wp_safe_redirect($edit);
        exit;
    }

    private function back(string $notice): void
    {
        wp_safe_redirect(add_query_arg('syncel_notice', $notice, $this->url()));
        exit;
    }

    /** @param array<string, string> $fields */
    private function button(string $action, string $label, array $fields = [], string $class = 'button'): void
    {
        echo '<form method="post" style="display:inline">';
        wp_nonce_field("syncel_{$action}");
        echo '<input type="hidden" name="syncel_action" value="' . esc_attr($action) . '">';
        foreach ($fields as $name => $value) {
            echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }
        echo '<button type="submit" class="' . esc_attr($class) . '">' . esc_html($label) . '</button></form>';
    }

    private static function status(string $status): string
    {
        return in_array($status, BlockPostType::STATUSES, true)
            ? __('Active', 'yoolab-synced-elements-for-yootheme-pro')
            : sprintf(/* translators: %s: status of a post, as WordPress names it */ __('Not shown (%s)', 'yoolab-synced-elements-for-yootheme-pro'), Typed::string(get_post_status_object($status)->label ?? $status));
    }

    private function title(\WP_Post $post): string
    {
        return $post->post_title !== '' ? $post->post_title : '#' . $post->ID;
    }

    private function url(): string
    {
        return add_query_arg('page', self::SLUG, admin_url('themes.php'));
    }
}
