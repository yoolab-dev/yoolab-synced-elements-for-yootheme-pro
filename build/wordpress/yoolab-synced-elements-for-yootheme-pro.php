<?php
/**
 * Plugin Name: Yoolab Synced Elements for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro
 * Description: Builder content stored once and placed on many pages; edit it in one place. Dynamic content resolves against each page.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-synced-elements-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use SyncedElements\ThemeVersion;
use YOOtheme\Application;
use YOOtheme\Config;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
// Priority 20: YOOtheme sets theme.version on after_setup_theme 10.
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    $version = \YOOtheme\app(Config::class)->get('theme.version');

    if (!ThemeVersion::supported($version)) {
        // No element, no output. Admins see why; the WARN is logged on admin requests only, so the
        // front end of an outdated site does not flood the log.
        if (is_admin()) {
            error_log(ThemeVersion::logLine($version)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- structured ERROR line, admin only
            add_action('admin_notices', function () use ($version) {
                if (!current_user_can('update_themes')) {
                    return;
                }
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html(sprintf(
                        'Yoolab Synced Elements for YOOtheme Pro is inactive: it needs YOOtheme Pro %2$s or later, and this site runs %1$s. Update YOOtheme Pro.',
                        is_string($version) && $version !== '' ? $version : '(unknown version)',
                        ThemeVersion::MINIMUM,
                    )),
                );
            });
        }

        return;
    }

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
