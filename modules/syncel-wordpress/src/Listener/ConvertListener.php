<?php

declare(strict_types=1);

namespace SyncedElements\WordPress\Listener;

use SyncedElements\Guard;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Path;

defined('ABSPATH') || exit();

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
        if (!current_user_can('edit_theme_options')) {
            return;
        }

        $this->config->set('customizer.syncel', ['convert' => true]);
        $this->metadata->set('script:syncel-convert', [
            'src' => Path::get('../../../syncel/assets/convert.js', __DIR__),
            'type' => 'module',
        ]);
    }
}
