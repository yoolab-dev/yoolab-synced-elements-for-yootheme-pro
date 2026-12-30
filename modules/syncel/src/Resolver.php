<?php

declare(strict_types=1);

namespace SyncedElements;

/**
 * Puts a block's content into an instance while the host page renders.
 *
 * Runs as the instance's `preload` transform in the `render` context only. YOOtheme applies a
 * node's pre-transforms before it walks the children, so the injected nodes then go through every
 * regular transform, the dynamic content resolver included, with the host page as their context
 * (proven in the PoC, also inside a parent multiple-items source). The editor and the save never
 * see the injected children: the page stores only the reference.
 */
final class Resolver
{
    public const TYPE = 'syncel_block';

    public const MAX_DEPTH = 5;

    public const MISSING = 'missing';

    public const CYCLE = 'cycle';

    public const DEPTH = 'depth';

    public const LIMIT = 'limit';

    /** Instances filled per request: caps the work a hand-written page with thousands of references can cause. */
    public const MAX_INSTANCES = 200;

    /** WARN lines per request, so a page full of missing references cannot flood the log. */
    public const MAX_LOG_LINES = 20;

    private int $injected = 0;

    /** @var array<int, string|null> block id => layout JSON, read once per request */
    private array $json = [];

    /** @var array<string, true> "id:reason" already logged in this request */
    private array $logged = [];

    /**
     * @param \Closure(string): ?object $load  the builder's load(): JSON to a prepared node tree
     * @param \Closure(string): void    $log   receives one structured WARN line
     */
    public function __construct(
        private readonly BlockStore $store,
        private readonly \Closure $load,
        private readonly \Closure $log,
    ) {}

    /**
     * Builder nodes are decoded JSON (stdClass); the element only calls this for such a node.
     *
     * @param \stdClass            $node   the instance node; its children are replaced
     * @param array<mixed> $params transform params; `path` = ancestors
     */
    public function inject(\stdClass $node, array $params): void
    {
        $node->children = [];
        $id = Node::blockId($node);

        if ($id === 0) {
            return;
        }

        $error = $this->guard($id, $params['path'] ?? []);

        if ($error === null && $this->injected >= self::MAX_INSTANCES) {
            $error = self::LIMIT;
        }

        if ($error === null) {
            // Loaded per instance, never shared: the render mutates the tree it walks, and each
            // instance resolves its dynamic content against its own context.
            $json = $this->json($id);
            $block = $json !== null ? ($this->load)($json) : null;

            if (is_object($block)) {
                ++$this->injected;
                $node->children = self::content(Node::type($block) === 'layout' ? Node::children($block) : [$block]);

                return;
            }

            $error = self::MISSING;
        }

        self::setProp($node, 'error', $error);
        $this->warn($id, $error);
    }

    /**
     * Detach on save: when the instance is marked `detach`, turn it into a plain Sublayout holding
     * a copy of the block's rows, so the page keeps the content and stops following the block.
     *
     * Runs as the `preload` transform in the `save` context: the stored page gets the copy, while
     * the open builder keeps showing the instance until it is reloaded (YOOtheme's save does not
     * send the layout back). A missing or cyclic block keeps the reference and drops the mark.
     *
     * @param array<mixed> $params
     */
    public function detach(\stdClass $node, array $params): void
    {
        if (!Node::prop($node, 'detach')) {
            return;
        }

        $id = Node::blockId($node);
        $json = $id > 0 && $this->guard($id, $params['path'] ?? []) === null ? $this->json($id) : null;
        $block = $json !== null ? ($this->load)($json) : null;

        if (!is_object($block)) {
            self::unsetProps($node, ['detach', 'error']);

            return;
        }

        // The copy first: after a fault the page must still hold the reference.
        $rows = self::rows($block);
        $node->type = 'fragment';
        $node->children = $rows;
        self::unsetProps($node, ['block', 'detach', 'error']);
    }

    /**
     * The block's content as Sublayout rows. Sections become their rows (section settings such as
     * the background are not kept); a row stays; an element gets a row and a column.
     *
     * @return list<object>
     */
    private static function rows(object $block): array
    {
        return match (Node::type($block)) {
            'layout' => array_merge(...array_map(
                static fn(object $child): array => Node::type($child) === 'section' ? Node::children($child) : self::rows($child),
                Node::children($block),
            ) ?: [[]]),
            'section' => Node::children($block),
            'row' => [$block],
            'column' => [(object) ['type' => 'row', 'children' => [$block]]],
            default => [(object) ['type' => 'row', 'children' => [(object) ['type' => 'column', 'children' => [$block]]]]],
        };
    }

    /**
     * An element block (an element or preset turned into a block) is stored in a section, row and
     * column added by Library::toLayout and marked there; an instance sits in a column, so it shows
     * that column's elements instead of a section inside a column.
     *
     * @param list<object> $children
     * @return list<object>
     */
    private static function content(array $children): array
    {
        $section = count($children) === 1 && Node::type($children[0]) === 'section' && Node::prop($children[0], SectionUnwrap::MARK) ? $children[0] : null;
        $rows = $section !== null ? Node::children($section) : [];
        $columns = count($rows) === 1 ? Node::children($rows[0]) : [];

        return count($columns) === 1 && Node::type($columns[0]) === 'column' ? Node::children($columns[0]) : $children;
    }

    /** @param list<string> $keys */
    private static function unsetProps(\stdClass $node, array $keys): void
    {
        if (is_object($node->props ?? null)) {
            foreach ($keys as $key) {
                unset($node->props->{$key});
            }

            return;
        }

        if (is_array($node->props ?? null)) {
            $props = $node->props;
            foreach ($keys as $key) {
                unset($props[$key]);
            }
            $node->props = $props;
        }
    }

    /** @param mixed $path ancestors of the instance, nearest first */
    private function guard(int $id, mixed $path): ?string
    {
        $depth = 0;

        foreach (is_iterable($path) ? $path : [] as $ancestor) {
            if (!is_object($ancestor) || Node::type($ancestor) !== self::TYPE) {
                continue;
            }

            if (Node::blockId($ancestor) === $id) {
                return self::CYCLE;
            }

            if (++$depth >= self::MAX_DEPTH) {
                return self::DEPTH;
            }
        }

        return null;
    }

    private function json(int $id): ?string
    {
        if (!array_key_exists($id, $this->json)) {
            $this->json[$id] = $this->store->layout($id);
        }

        return $this->json[$id];
    }

    private function warn(int $id, string $reason): void
    {
        if (isset($this->logged["{$id}:{$reason}"]) || count($this->logged) >= self::MAX_LOG_LINES) {
            return;
        }

        $this->logged["{$id}:{$reason}"] = true;
        ($this->log)(sprintf('event=syncel.block_unavailable level=WARN block=%d reason=%s', $id, $reason));
    }

    private static function setProp(\stdClass $node, string $key, mixed $value): void
    {
        if (is_object($node->props ?? null)) {
            $node->props->{$key} = $value;

            return;
        }

        $props = is_array($node->props ?? null) ? $node->props : [];
        $props[$key] = $value;
        $node->props = $props;
    }
}
