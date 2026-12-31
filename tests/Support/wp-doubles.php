<?php

/*
 * Minimal test doubles for the WordPress pieces the block store and the "Used in" index touch. Unit tests run without
 * WordPress; these mirror only the behaviour the adapter relies on, and answer from $GLOBALS['wp_site']. The functions
 * stand in the adapter's own namespace, where PHP looks first. The real signatures are checked by PHPStan against stubs
 * generated from WordPress's code (phpstan.neon).
 */

declare(strict_types=1);

namespace {
    if (!class_exists(WP_Post::class, false)) {
        final class WP_Post
        {
            public function __construct(
                public int $ID,
                public string $post_type = 'page',
                public string $post_status = 'publish',
                public string $post_content = '',
                public string $post_title = '',
            ) {}
        }

        /** Records the query it is asked to prepare; get_col() answers with $ids. */
        final class wpdb
        {
            public string $posts = 'wp_posts';

            /** @var list<array<int, mixed>> */
            public array $prepared = [];

            /** @param list<mixed> $ids */
            public function __construct(public array $ids = []) {}

            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }

            public function prepare(string $query, mixed ...$args): string
            {
                $this->prepared[] = [$query, ...$args];

                return $query;
            }

            /** @return list<mixed> */
            public function get_col(string $query): array
            {
                return $this->ids;
            }
        }
    }
}

namespace YOOtheme {
    if (!class_exists(Url::class, false)) {
        final class Url
        {
            /** @param array<string, mixed> $parameters */
            public static function route(string $pattern = '', array $parameters = []): string
            {
                return $pattern . '?' . http_build_query($parameters);
            }
        }
    }
}

namespace SyncedElements\WordPress {
    if (!function_exists(__NAMESPACE__ . '\get_post')) {
        function get_post(int $id): ?\WP_Post
        {
            return $GLOBALS['wp_site']['posts'][$id] ?? null;
        }

        /**
         * @param array<string, mixed> $args
         * @return array<int, \WP_Post>
         */
        function get_posts(array $args): array
        {
            $GLOBALS['wp_site']['asked'][] = $args;

            return $GLOBALS['wp_site']['found'] ?? [];
        }

        /** @return array<string, string> */
        function get_post_types(): array
        {
            return ['post' => 'post', 'page' => 'page', 'attachment' => 'attachment', 'revision' => 'revision', 'nav_menu_item' => 'nav_menu_item', 'syncel_block' => 'syncel_block'];
        }

        function wp_is_post_autosave(int $id): int|false
        {
            return in_array($id, $GLOBALS['wp_site']['autosaves'] ?? [], true) ? 1 : false;
        }

        /** @return list<mixed> */
        function get_post_meta(int $id, string $key, bool $single = false): array
        {
            return $GLOBALS['wp_site']['meta'][$id][$key] ?? [];
        }

        function delete_post_meta(int $id, string $key): bool
        {
            $GLOBALS['wp_site']['writes'][] = ['delete', $id, $key];
            unset($GLOBALS['wp_site']['meta'][$id][$key]);

            return true;
        }

        function add_post_meta(int $id, string $key, mixed $value): int
        {
            $GLOBALS['wp_site']['writes'][] = ['add', $id, $key, $value];
            $GLOBALS['wp_site']['meta'][$id][$key][] = $value;

            return 1;
        }

        function update_option(string $name, mixed $value, bool $autoload = true): bool
        {
            $GLOBALS['wp_site']['options'][$name] = [$value, $autoload];

            return true;
        }

        function current_user_can(string $capability, mixed ...$args): bool
        {
            return $GLOBALS['wp_site']['can'] ?? true;
        }

        function get_permalink(int|\WP_Post $post): string|false
        {
            $id = is_int($post) ? $post : $post->ID;

            return array_key_exists($id, $GLOBALS['wp_site']['links'] ?? []) ? $GLOBALS['wp_site']['links'][$id] : "https://site.example/?p={$id}";
        }

        function is_singular(): bool
        {
            return ($GLOBALS['wp_site']['queried'] ?? 0) > 0;
        }

        function get_queried_object_id(): int
        {
            return $GLOBALS['wp_site']['queried'] ?? 0;
        }
    }
}
