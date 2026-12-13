<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
class PlgSystemSyncel extends CMSPlugin implements SubscriberInterface
{
    /** @return array<string, string> */
    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise' => 'onAfterInitialise'];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        require __DIR__ . '/vendor/autoload.php';

        // Site and administrator: the customizer runs in the administrator.
        Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    }
}
