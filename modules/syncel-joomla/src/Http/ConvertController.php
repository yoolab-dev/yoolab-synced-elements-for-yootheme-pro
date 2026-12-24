<?php

declare(strict_types=1);

namespace SyncedElements\Joomla\Http;

use Joomla\CMS\Factory;
use SyncedElements\Convert;
use SyncedElements\Joomla\AdminScreen;
use SyncedElements\Joomla\JoomlaBlockStore;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

defined('_JEXEC') || exit();

/**
 * "Convert to synced element" from the builder: stores the node the customizer script sent as a new
 * block and returns the id; the script then replaces the node with an instance.
 *
 * YOOtheme's route guards apply (customizer access + CSRF header); creating a block also needs the
 * right to create articles, the same as on the library screen.
 */
final class ConvertController
{
    public static function convert(Request $request, Response $response, JoomlaBlockStore $store): Response
    {
        if (!AdminScreen::mayCreate(Factory::getApplication()->getIdentity())) {
            return $response->withJson(['message' => 'Insufficient User Rights.'], 403);
        }

        $layout = Convert::layout($request->getParam('node'));
        if ($layout === null) {
            return $response->withJson(['message' => 'This cannot become a synced element.'], 400);
        }

        $title = Convert::title($request->getParam('title', ''));
        $id = $store->create($title, $layout);
        if ($id === 0) {
            return $response->withJson(['message' => 'The synced element could not be saved.'], 500);
        }

        return $response->withJson(['id' => $id, 'title' => $title]);
    }
}
