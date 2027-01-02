<?php

defined('_JEXEC') or exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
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
            $problems[] = $this->requirement('PHP', '8.4', PHP_VERSION);
        }
        // The releases that fixed the critical 2026 core advisories (CVE-2026-133347 last).
        $minimum = version_compare(JVERSION, '6.0', '>=') ? '6.2.2' : '5.4.12';
        if (version_compare(JVERSION, $minimum, '<')) {
            $problems[] = $this->requirement('Joomla', $minimum, JVERSION);
        }
        if ($problems === []) {
            return true;
        }

        $needed = isset($problems[1]) ? $this->text('AND', '%first% and %second%', ['%first%' => $problems[0], '%second%' => $problems[1]]) : $problems[0];
        Factory::getApplication()->enqueueMessage(
            htmlspecialchars($this->text('NEEDS', 'Yoolab Synced Elements for YOOtheme Pro needs %needed%. Nothing was installed.', ['%needed%' => $needed]), ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    private function requirement(string $product, string $minimum, string $version): string
    {
        return $this->text('REQUIREMENT', '%product% %minimum% or newer (this site runs %version%)', ['%product%' => $product, '%minimum%' => $minimum, '%version%' => $version]);
    }

    /**
     * A message in the administrator's language. Joomla loads the package's .sys.ini files before it runs this script;
     * without them it would show the bare key, so the English text stands in.
     *
     * @param array<string, string> $values
     */
    private function text(string $key, string $english, array $values): string
    {
        $key = 'PLG_SYSTEM_SYNCEL_' . $key;
        $text = Text::_($key);

        return strtr($text === $key ? $english : $text, $values);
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

        // The plugin's own classes are not loaded here. Joomla's container declares no type for what it hands out.
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        if (!$db instanceof DatabaseInterface) {
            return true;
        }

        $found = $db->setQuery($this->query($db)->select('MIN(' . $this->name($db, 'id') . ')')->from($this->name($db, '#__categories'))
            ->where($this->name($db, 'extension') . ' = ' . $db->quote('com_content'))
            ->where($this->name($db, 'note') . ' = ' . $db->quote('Yoolab Synced Elements for YOOtheme Pro')))->loadResult();
        $category = is_numeric($found) ? (int) $found : 0;
        if ($category > 0) {
            $db->setQuery($this->query($db)->update($this->name($db, '#__extensions'))
                ->set($this->name($db, 'params') . ' = ' . $db->quote('{"category":' . $category . '}'))
                ->where($this->name($db, 'type') . ' = ' . $db->quote('plugin'))
                ->where($this->name($db, 'folder') . ' = ' . $db->quote('system'))
                ->where($this->name($db, 'element') . ' = ' . $db->quote('syncel')))->execute();
        }

        return true;
    }

    /** A new query. Joomla 5.4's DatabaseInterface has no createQuery(), only its drivers have it; Joomla 6 declares it. */
    private function query(DatabaseInterface $db): \Joomla\Database\QueryInterface
    {
        return $db instanceof DatabaseDriver ? $db->createQuery() : $db->getQuery(true);
    }

    /** quoteName() declares "array|string" whatever it is given; one name gives one string. */
    private function name(DatabaseInterface $db, string $name): string
    {
        $quoted = $db->quoteName($name);
        if (!is_string($quoted)) {
            throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
        }

        return $quoted;
    }
};
