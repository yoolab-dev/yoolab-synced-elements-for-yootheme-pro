<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;

/** Installer script: refuses PHP below 8.3 (Joomla ignores a minimum PHP in the manifest). */
class PlgSystemSyncelInstallerScript
{
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // The only guard: the plugin's code targets PHP 8.3 and would break every request on older
        // PHP with a parse error.
        if ($type === 'uninstall' || PHP_VERSION_ID >= 80300) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Synced Elements for YOOtheme Pro needs PHP 8.3 or newer (this site runs ' . PHP_VERSION . '). Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }
}
