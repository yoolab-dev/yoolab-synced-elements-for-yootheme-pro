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
     * @param array<string, mixed> $params transform params; `path` = ancestors
     */
    public function inject(\stdClass $node, array $params): void
    {
        $node->children = [];
        $id = Node::blockId($node);

        if ($id === 0) {
            return;
        }

        $error = $this->guard($id, $params['path'] ?? []);

        if ($error === null) {
            // Loaded per instance, never shared: the render mutates the tree it walks, and each
            // instance resolves its dynamic content against its own context.
            $json = $this->json($id);
            $block = $json !== null ? ($this->load)($json) : null;

            if (is_object($block)) {
                $node->children = Node::type($block) === 'layout' ? Node::children($block) : [$block];

                return;
            }

            $error = self::MISSING;
        }

        self::setProp($node, 'error', $error);
        $this->warn($id, $error);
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
        if (isset($this->logged["{$id}:{$reason}"])) {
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
