<?php

/**
 * Runs when the plugin is deleted from Plugins. Removes the "Used in" index. Blocks (posts of
 * type `syncel_block`) are kept on purpose: they hold layouts someone designed, and instances on
 * other pages still point to them.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

$syncelUninstallSite = static function (): void {
    delete_post_meta_by_key('_syncel_uses');
    delete_option('syncel_indexed');
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $syncelSiteId) {
        switch_to_blog((int) $syncelSiteId);
        $syncelUninstallSite();
        restore_current_blog();
    }
} else {
    $syncelUninstallSite();
}
