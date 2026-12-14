<?php

declare(strict_types=1);

namespace SyncedElements\WordPress\Http;

use SyncedElements\Library;
use SyncedElements\Node;
use SyncedElements\WordPress\WpBlockStore;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

defined('ABSPATH') || exit();

/**
 * Spike S1: "Convert to synced element" from the builder. The customizer script sends the node the
 * user clicked "Save in Library" on; this stores it as a new block and returns the id, and the
 * script replaces the node with an instance of that block.
 *
 * YOOtheme's route guards apply (customizer access + CSRF header); the block is created only for
 * users who may manage blocks, the same right as Appearance → Synced Elements.
 */
final class ConvertController
{
    /** Largest node accepted, as JSON. A page section is a few kilobytes. */
    public const MAX_BYTES = 1_000_000;

    public static function convert(Request $request, Response $response, WpBlockStore $store): Response
    {
        if (!current_user_can('edit_theme_options')) {
            return $response->withJson(['message' => 'Insufficient User Rights.'], 403);
        }

        $node = $request->getParam('node');
        $json = is_array($node) ? wp_json_encode($node) : false;
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return $response->withJson(['message' => 'Invalid node.'], 400);
        }

        $decoded = json_decode($json);
        $type = is_object($decoded) ? Node::type($decoded) : '';
        // The page itself is not a block; an instance is already one.
        if ($type === '' || $type === 'layout' || $type === \SyncedElements\Resolver::TYPE) {
            return $response->withJson(['message' => 'This cannot become a synced element.'], 400);
        }

        $layout = Library::toLayout($decoded);
        $title = sanitize_text_field((string) $request->getParam('title', ''));
        $id = $layout !== null ? $store->create($title !== '' ? $title : 'Synced element', $layout) : 0;
        if ($id === 0) {
            return $response->withJson(['message' => 'The synced element could not be saved.'], 500);
        }

        return $response->withJson(['id' => $id, 'title' => get_the_title($id)]);
    }
}
