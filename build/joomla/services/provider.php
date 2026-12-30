<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Plugin\System\Syncel\Extension\Syncel;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (): PluginInterface {
            $config = [];
            foreach ((array) PluginHelper::getPlugin('system', 'syncel') as $name => $value) {
                $config[(string) $name] = $value;
            }
            try {
                $autoload = dirname(__DIR__) . '/modules/syncel/autoload.php';
                // Requiring a missing file ends the request; no catch would see it.
                is_file($autoload) || throw new \RuntimeException('Missing file: autoload.php');
                require_once $autoload;
                $plugin = new Syncel($config);
            } catch (\Throwable $e) {
                // A file is missing or cut short, after an interrupted update for example: the site goes on without the plugin.
                error_log('syncel ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
                $plugin = new class ($config) extends CMSPlugin {};
            }
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }
};
