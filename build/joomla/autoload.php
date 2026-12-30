<?php

declare(strict_types=1);

defined('_JEXEC') || exit();

// Only for the seconds after an update from 0.3.0: OPcache may still run its plugin class, which loads the classes from here.
// Nothing in this version uses it.
require_once __DIR__ . '/modules/syncel/autoload.php';
