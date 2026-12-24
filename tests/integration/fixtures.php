<?php

/**
 * Render fixtures for the shared WordPress sandbox (needs YOOtheme Pro, so local only):
 *   wp eval-file wp-content/plugins/yoolab-synced-elements-for-yootheme-pro/tests/integration/fixtures.php
 * Idempotent by slug. Prints the ids and the expected texts as JSON for check.sh.
 * No strict_types declaration: WP-CLI's eval-file does not allow it.
 */

$upsert = static function (string $type, string $slug, string $title, string $content, string $status = 'publish'): int {
    $existing = get_page_by_path($slug, OBJECT, $type);
    $data = [
        'post_type' => $type,
        'post_name' => $slug,
        'post_title' => $title,
        'post_status' => $status,
        // wp_insert_post unslashes its input; slash so JSON backslashes survive.
        'post_content' => wp_slash($content),
    ];
    if ($existing) {
        $data['ID'] = $existing->ID;
    }
    $id = wp_insert_post($data, true);
    if (is_wp_error($id)) {
        fwrite(STDERR, "insert failed for {$slug}: " . $id->get_error_message() . "\n");
        exit(1);
    }

    return (int) $id;
};

$node = static fn(string $type, array $props = [], array $children = [], ?array $source = null): array => array_filter(
    ['type' => $type, 'props' => (object) $props, 'children' => $children, 'source' => $source],
    static fn($v) => $v !== null && $v !== [],
);
// Stored like YOOtheme stores a layout: one HTML comment.
$store = static fn(array $layout): string => '<!-- ' . wp_json_encode($layout) . ' -->';
$layout = static fn(array $elements): array => $node('layout', [], [
    $node('section', ['style' => 'default'], [$node('row', [], [$node('column', ['width_medium' => '1-1'], $elements)])]),
]);
$use = static fn(int $id): array => $node('syncel_block', ['block' => $id]);
$text = static fn(string $content, string $class = ''): array => $node('text', array_filter(['content' => $content, 'class' => $class]));
$block = 'syncel_block';

// Shared block: static text, the CURRENT page title and the site title (dynamic).
$ctaId = $upsert($block, 'syncel-it-cta', 'IT CTA', $store($layout([
    $text('SYNCEL-STATIC'),
    $node('headline', ['content' => 'fallback-page-title', 'class' => 'syncel-it-page'], [], ['query' => ['name' => 'pages.singlePage'], 'props' => ['content' => ['name' => 'title']]]),
    $node('text', ['content' => 'fallback-site-title', 'class' => 'syncel-it-site'], [], ['query' => ['name' => 'site'], 'props' => ['content' => ['name' => 'title']]]),
])), 'private');

$pageA = $upsert('page', 'syncel-it-alpha', 'Syncel Alpha', $store($layout([$use($ctaId)])));
$pageB = $upsert('page', 'syncel-it-bravo', 'Syncel Bravo', $store($layout([$use($ctaId), $use(999999)])));

// Refused sources: a private page of another type, and a draft block.
$secretId = $upsert('page', 'syncel-it-secret', 'Syncel Secret', $store($layout([$text('SYNCEL-SECRET-PAGE')])), 'private');
$draftId = $upsert($block, 'syncel-it-draft', 'IT Draft', $store($layout([$text('SYNCEL-DRAFT-BLOCK')])), 'draft');
$pageRefused = $upsert('page', 'syncel-it-refused', 'Syncel Refused', $store($layout([$text('SYNCEL-HOST'), $use($secretId), $use($draftId)])));

// A block that contains itself.
$selfId = $upsert($block, 'syncel-it-self', 'IT Self', '', 'private');
$upsert($block, 'syncel-it-self', 'IT Self', $store($layout([$text('SYNCEL-SELF-OUTER'), $use($selfId)])), 'private');
$pageCycle = $upsert('page', 'syncel-it-cycle', 'Syncel Cycle', $store($layout([$use($selfId)])));

// Parent source: a Sublayout repeating over 3 posts holds a block whose headline is #parent title.
$cardId = $upsert($block, 'syncel-it-card', 'IT Card', $store($layout([
    $node('headline', ['content' => 'fallback-item', 'class' => 'syncel-it-item'], [], ['query' => ['name' => '#parent'], 'props' => ['content' => ['name' => 'title']]]),
])), 'private');
$pageLoop = $upsert('page', 'syncel-it-loop', 'Syncel Loop', $store($node('layout', [], [
    $node('section', ['style' => 'default'], [$node('row', [], [$node('column', [], [
        $node('fragment', [], [$node('row', [], [$node('column', [], [$use($cardId)])])], ['query' => ['name' => 'posts.customPosts', 'arguments' => ['limit' => 3]]]),
    ])])]),
])));
$loopTitles = array_map(
    static fn(WP_Post $p): string => $p->post_title,
    get_posts(['numberposts' => 3, 'post_type' => 'post', 'post_status' => 'publish']),
);

echo wp_json_encode(compact('ctaId', 'pageA', 'pageB', 'secretId', 'draftId', 'pageRefused', 'selfId', 'pageCycle', 'cardId', 'pageLoop', 'loopTitles')) . "\n";
