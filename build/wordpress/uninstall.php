<?php

/**
 * Runs when the plugin is deleted from Plugins. Blocks (posts of type `syncel_block`) are kept on
 * purpose: they hold layouts someone designed, and instances on other pages still point to them.
 * The plugin creates no options yet; the "Used in" index (0.1.0, M2) will be removed here.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();
