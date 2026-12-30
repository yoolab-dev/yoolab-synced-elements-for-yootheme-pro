<?php

defined('_JEXEC') or exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;

/**
 * Installer script: refuses PHP or Joomla below the floor (Joomla ignores a minimum PHP in the
 * manifest). Uninstalling keeps the blocks: they are ordinary articles in the category "Synced
 * Elements", and deleting them would lose layouts.
 */
return new class () implements InstallerScriptInterface {
    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /** This file keeps to syntax older PHP can read: the plugin's own code targets PHP 8.4. */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $problems = [];
        if (PHP_VERSION_ID < 80400) {
            $problems[] = 'PHP 8.4 or newer (this site runs ' . PHP_VERSION . ')';
        }
        // The releases that fixed the critical 2026 core advisories (CVE-2026-133347 last).
        $minimum = version_compare(JVERSION, '6.0', '>=') ? '6.2.2' : '5.4.12';
        if (version_compare(JVERSION, $minimum, '<')) {
            $problems[] = 'Joomla ' . $minimum . ' or newer (this site runs ' . JVERSION . ')';
        }
        if ($problems === []) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Yoolab Synced Elements for YOOtheme Pro needs ' . implode(' and ', $problems) . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    /**
     * Uninstalling removes the plugin's params, and with them the id of the blocks' category. A new
     * install finds the category again by the note the plugin gave it (BlockCategory::NOTE), so the
     * blocks kept from before work at once.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type !== 'install') {
            return true;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $found = $db->setQuery($db->createQuery()->select('MIN(' . $db->quoteName('id') . ')')->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
            ->where($db->quoteName('note') . ' = ' . $db->quote('Yoolab Synced Elements for YOOtheme Pro')))->loadResult();
        $category = is_numeric($found) ? (int) $found : 0;
        if ($category > 0) {
            $db->setQuery($db->createQuery()->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote('{"category":' . $category . '}'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('syncel')))->execute();
        }

        return true;
    }
};
