<?php
/**
 * Plugin Name: Yoolab Synced Elements for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro
 * Description: Builder content stored once and placed on many pages; edit it in one place. Dynamic content resolves against each page.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-synced-elements-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use SyncedElements\ThemeVersion;
use YOOtheme\Application;
use YOOtheme\Config;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-synced-elements-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-synced-elements-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/syncel-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/syncel-wordpress/src/Updates.php';
    (new \SyncedElements\WordPress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro',
        'yoolab-synced-elements-for-yootheme-pro',
        'Yoolab Synced Elements for YOOtheme Pro',
    ))->register();
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
// Priority 20: YOOtheme sets theme.version on after_setup_theme 10.
add_action('after_setup_theme', static function (): void {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    try {
        // Requiring a missing file ends the request; no catch would see it.
        is_file(__DIR__ . '/modules/syncel/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/modules/syncel/autoload.php';

        $version = \YOOtheme\app(Config::class)->get('theme.version');
        if (ThemeVersion::supported($version)) {
            Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');

            return;
        }
    } catch (\Throwable $e) {
        // A damaged installation, an interrupted update for example: the site goes on without the plugin. Uses none of its files.
        error_log('syncel ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- structured ERROR line
        add_action('admin_notices', static function (): void {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab Synced Elements could not start. Pages show nothing where a synced element is placed until the plugin works again; nothing is deleted. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-synced-elements-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    // No element, no output. Admins see why; the WARN is logged on admin requests only, so the
    // front end of an outdated site does not flood the log.
    if (is_admin()) {
        error_log(ThemeVersion::logLine($version)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- structured WARN line, admin only
        add_action('admin_notices', static function () use ($version): void {
            if (!current_user_can('update_themes')) {
                return;
            }
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html(sprintf(
                    /* translators: 1: installed version of YOOtheme Pro, 2: version it needs */
                    __('Yoolab Synced Elements for YOOtheme Pro is inactive: it needs YOOtheme Pro %2$s or later, and this site runs %1$s. Update YOOtheme Pro.', 'yoolab-synced-elements-for-yootheme-pro'),
                    is_string($version) && $version !== '' ? $version : __('(unknown version)', 'yoolab-synced-elements-for-yootheme-pro'),
                    ThemeVersion::MINIMUM,
                )),
            );
        });
    }
}, 20);
