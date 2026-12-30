<?php

declare(strict_types=1);

namespace SyncedElements\WordPress\Http;

use SyncedElements\Typed;
use SyncedElements\Convert;
use SyncedElements\WordPress\WpBlockStore;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

defined('ABSPATH') || exit();

/**
 * "Convert to synced element" from the builder. The customizer script sends the node the user
 * clicked "Save in Library" on; this stores it as a new block and returns the id, and the script
 * replaces the node with an instance of that block.
 *
 * YOOtheme's route guards apply (customizer access + CSRF header); the block is created only for
 * users who may manage blocks, the same right as Appearance → Synced Elements.
 */
final class ConvertController
{
    public static function convert(Request $request, Response $response, WpBlockStore $store): Response
    {
        if (!current_user_can('edit_theme_options')) {
            return $response->withJson(['message' => 'Insufficient User Rights.'], 403);
        }

        $layout = Convert::layout($request->getParam('node'));
        if ($layout === null) {
            return $response->withJson(['message' => 'This cannot become a synced element.'], 400);
        }

        $title = Convert::title(sanitize_text_field(Typed::string($request->getParam('title'))));
        $id = $store->create($title, $layout);
        if ($id === 0) {
            return $response->withJson(['message' => 'The synced element could not be saved.'], 500);
        }

        // Not get_the_title(): it says "Private: …", because a synced element is a private post.
        return $response->withJson(['id' => $id, 'title' => $title]);
    }
}
