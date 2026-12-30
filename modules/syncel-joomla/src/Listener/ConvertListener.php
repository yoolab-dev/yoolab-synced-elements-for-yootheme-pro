<?php

declare(strict_types=1);

namespace SyncedElements\Joomla\Listener;

use Joomla\CMS\Factory;
use SyncedElements\Guard;
use SyncedElements\Joomla\AdminScreen;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Path;

defined('_JEXEC') || exit();

/** `customizer.init`: loads the "Convert to synced element" script for users who may create blocks. */
final class ConvertListener
{
    public function __construct(
        private readonly Config $config,
        private readonly Metadata $metadata,
    ) {}

    public function handle(): void
    {
        Guard::run('convert button', $this->add(...));
    }

    private function add(): void
    {
        if (!AdminScreen::mayCreate(Factory::getApplication()->getIdentity())) {
            return;
        }

        $this->config->set('customizer.syncel', ['convert' => true]);
        $this->metadata->set('script:syncel-convert', [
            'src' => Path::get('../../../syncel/assets/convert.js', __DIR__),
            'type' => 'module',
        ]);
    }
}
