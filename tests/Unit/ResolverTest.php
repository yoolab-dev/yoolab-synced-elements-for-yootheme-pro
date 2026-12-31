<?php

declare(strict_types=1);

use SyncedElements\BlockStore;
use SyncedElements\Resolver;

/**
 * @param array<int, string> $blocks block id => layout JSON
 * @param list<string>       $log    receives the WARN lines
 * @param array<int, int>    $reads  block id => store reads
 */
function resolver(array $blocks, array &$log = [], array &$reads = []): Resolver
{
    $store = new class ($blocks, $reads) implements BlockStore {
        /** @param array<int, string> $blocks @param array<int, int> $reads */
        public function __construct(private array $blocks, private array &$reads) {}

        public function layout(int $id): ?string
        {
            $this->reads[$id] = ($this->reads[$id] ?? 0) + 1;

            return $this->blocks[$id] ?? null;
        }

        public function all(): array
        {
            return [];
        }

        public function editUrl(int $id, string $return = ''): ?string
        {
            return null;
        }
    };

    return new Resolver(
        $store,
        static fn(string $json): ?object => is_object($node = json_decode($json)) ? $node : null,
        static function (string $line) use (&$log): void {
            $log[] = $line;
        },
    );
}

function instance(mixed $block): object
{
    return (object) ['type' => Resolver::TYPE, 'props' => ['block' => $block], 'children' => [(object) ['type' => 'stale']]];
}

const LAYOUT = '{"type":"layout","children":[{"type":"section","children":[]},{"type":"section","children":[]}]}';

it('injects the children of a layout root', function () {
    $node = instance(7);
    resolver([7 => LAYOUT])->inject($node, ['path' => []]);

    expect($node->children)->toHaveCount(2)
        ->and($node->children[0]->type)->toBe('section')
        ->and($node->props)->not->toHaveKey('error');
});

it('injects a non-layout root as the only child', function () {
    $node = instance('7');
    resolver([7 => '{"type":"headline","props":{"content":"Hi"}}'])->inject($node, []);

    expect($node->children)->toHaveCount(1)
        ->and($node->children[0]->type)->toBe('headline');
});

it('leaves an instance without a block empty and silent', function (mixed $block) {
    $log = [];
    $node = instance($block);
    resolver([7 => LAYOUT], $log)->inject($node, []);

    expect($node->children)->toBe([])
        ->and($node->props)->not->toHaveKey('error')
        ->and($log)->toBe([]);
})->with([[null], [''], [0], [-3], ['7abc'], [[7]]]);

it('marks a missing block and logs it once per request', function () {
    $log = [];
    $resolver = resolver([], $log);
    $a = instance(9);
    $b = instance(9);
    $resolver->inject($a, []);
    $resolver->inject($b, []);

    expect($a->children)->toBe([])
        ->and($a->props['error'])->toBe(Resolver::MISSING)
        ->and($b->props['error'])->toBe(Resolver::MISSING)
        ->and($log)->toBe(['event=syncel.block_unavailable level=WARN block=9 reason=missing']);
});

it('marks a block whose JSON does not load as missing', function () {
    $node = instance(7);
    resolver([7 => 'not json'])->inject($node, []);

    expect($node->props['error'])->toBe(Resolver::MISSING);
});

it('refuses a block placed inside itself', function () {
    $node = instance(7);
    $path = [(object) ['type' => 'column'], instance(3), (object) ['type' => Resolver::TYPE, 'props' => (object) ['block' => 7]]];
    resolver([7 => LAYOUT])->inject($node, ['path' => $path]);

    expect($node->children)->toBe([])
        ->and($node->props['error'])->toBe(Resolver::CYCLE);
});

it('stops at the maximum nesting depth', function () {
    $path = array_map(static fn(int $id): object => instance($id), range(1, Resolver::MAX_DEPTH));
    $node = instance(99);
    resolver([99 => LAYOUT])->inject($node, ['path' => $path]);

    expect($node->props['error'])->toBe(Resolver::DEPTH);

    $ok = instance(99);
    resolver([99 => LAYOUT])->inject($ok, ['path' => array_slice($path, 1)]);
    expect($ok->children)->toHaveCount(2);
});

it('reads the store once per block but gives each instance its own tree', function () {
    $reads = [];
    $log = [];
    $resolver = resolver([7 => LAYOUT], $log, $reads);
    $a = instance(7);
    $b = instance(7);
    $resolver->inject($a, []);
    $resolver->inject($b, []);

    expect($reads)->toBe([7 => 1])
        ->and($a->children[0])->not->toBe($b->children[0]);
});

it('writes the error into object props too', function () {
    $node = (object) ['type' => Resolver::TYPE, 'props' => (object) ['block' => 5]];
    resolver([])->inject($node, []);

    expect($node->props->error)->toBe(Resolver::MISSING);
});

const TWO_SECTIONS = '{"type":"layout","children":[{"type":"section","props":{"style":"primary"},"children":[{"type":"row","children":[]}]},{"type":"section","children":[{"type":"row","children":[]},{"type":"row","children":[]}]}]}';

function marked(int $block, array $extra = []): stdClass
{
    return (object) ['type' => Resolver::TYPE, 'props' => ['block' => $block, 'detach' => true, 'class' => 'keep'] + $extra];
}

it('detaches an instance into a Sublayout holding the block rows', function () {
    $node = marked(7, ['error' => 'missing']);
    resolver([7 => TWO_SECTIONS])->detach($node, []);

    expect($node->type)->toBe('fragment')
        ->and($node->children)->toHaveCount(3)
        ->and($node->children[0]->type)->toBe('row')
        ->and($node->props)->toBe(['class' => 'keep']);
});

it('detaches a single element block into a row and a column', function () {
    $node = marked(7);
    resolver([7 => '{"type":"button","props":{"content":"Go"}}'])->detach($node, []);

    expect($node->type)->toBe('fragment')
        ->and($node->children[0]->type)->toBe('row')
        ->and($node->children[0]->children[0]->type)->toBe('column')
        ->and($node->children[0]->children[0]->children[0]->type)->toBe('button');
});

it('leaves an unmarked instance as a reference on save', function () {
    $node = (object) ['type' => Resolver::TYPE, 'props' => ['block' => 7]];
    resolver([7 => TWO_SECTIONS])->detach($node, []);

    expect($node->type)->toBe(Resolver::TYPE)
        ->and($node)->not->toHaveProperty('children');
});

it('keeps the reference and drops the mark when the block is missing or cyclic', function () {
    $missing = marked(9);
    resolver([])->detach($missing, []);

    $cyclic = marked(7);
    resolver([7 => TWO_SECTIONS])->detach($cyclic, ['path' => [(object) ['type' => Resolver::TYPE, 'props' => ['block' => 7]]]]);

    expect($missing->type)->toBe(Resolver::TYPE)
        ->and($missing->props)->toBe(['block' => 9, 'class' => 'keep'])
        ->and($cyclic->type)->toBe(Resolver::TYPE)
        ->and($cyclic->props)->not->toHaveKey('detach');
});

it('stops filling instances past the per-request budget', function () {
    $log = [];
    $resolver = resolver([7 => LAYOUT], $log);
    for ($i = 0; $i < Resolver::MAX_INSTANCES; $i++) {
        $resolver->inject(instance(7), ['path' => []]);
    }
    $over = instance(7);
    $resolver->inject($over, ['path' => []]);

    expect($over->children)->toBe([])
        ->and($over->props['error'])->toBe(Resolver::LIMIT)
        ->and($log)->toHaveCount(1);
});

it('caps the WARN lines per request', function () {
    $log = [];
    $resolver = resolver([], $log);
    for ($id = 1; $id <= Resolver::MAX_LOG_LINES + 5; $id++) {
        $resolver->inject(instance($id), ['path' => []]);
    }

    expect($log)->toHaveCount(Resolver::MAX_LOG_LINES);
});

it('shows an element block as its elements, not as a section in a column', function () {
    $element = SyncedElements\Library::toLayout((object) ['type' => 'headline', 'props' => ['content' => 'Hi']]);
    $node = instance(7);
    resolver([7 => json_encode($element)])->inject($node, ['path' => []]);

    expect($node->children)->toHaveCount(1)
        ->and($node->children[0]->type)->toBe('headline');
});

it('keeps a real section block as a section', function () {
    $node = instance(7);
    resolver([7 => '{"type":"layout","children":[{"type":"section","props":{"style":"muted"},"children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline"}]}]}]}]}'])->inject($node, ['path' => []]);

    expect($node->children[0]->type)->toBe('section');
});

// --- Found by the mutation run: the suite let these wrong answers through.

it('counts only synced elements among the ancestors, however deep the page nests', function () {
    $plain = array_map(static fn(string $type): object => (object) ['type' => $type], ['column', 'row', 'section', 'fragment', 'column', 'row', 'section', 'layout']);
    $node = instance(7);
    $log = [];
    resolver([7 => LAYOUT], $log)->inject($node, ['path' => [...$plain, 'not a node', null]]);

    expect($node->children)->toHaveCount(2)
        ->and($node->props)->toBe(['block' => 7])
        ->and($log)->toBe([]);
});

it('keeps the other props of an instance when it writes the error', function () {
    $node = (object) ['type' => Resolver::TYPE, 'props' => ['block' => 5, 'class' => 'keep']];
    resolver([])->inject($node, []);

    expect($node->props)->toBe(['block' => 5, 'class' => 'keep', 'error' => Resolver::MISSING]);
});

it('leaves an instance without props alone and does not ask the store', function () {
    $node = (object) ['type' => Resolver::TYPE];
    $reads = [];
    $log = [];
    resolver([0 => LAYOUT], $log, $reads)->inject($node, ['path' => [(object) ['type' => Resolver::TYPE]]]);

    expect($node->children)->toBe([])
        ->and($node)->not->toHaveProperty('props')
        ->and($reads)->toBe([])
        ->and($log)->toBe([]);
});

it('drops the mark and the old error when the block to detach is missing', function () {
    $node = marked(9, ['error' => Resolver::MISSING]);
    resolver([])->detach($node, []);

    expect($node->type)->toBe(Resolver::TYPE)
        ->and($node->props)->toBe(['block' => 9, 'class' => 'keep']);
});

it('detaches a node as the builder sends it, with props as an object', function () {
    $node = (object) ['type' => Resolver::TYPE, 'props' => (object) ['block' => 7, 'detach' => true, 'class' => 'keep', 'error' => 'missing']];
    resolver([7 => TWO_SECTIONS])->detach($node, []);

    $missing = (object) ['type' => Resolver::TYPE, 'props' => (object) ['block' => 9, 'detach' => true, 'class' => 'keep', 'error' => 'missing']];
    resolver([])->detach($missing, []);

    expect($node->type)->toBe('fragment')
        ->and(get_object_vars($node->props))->toBe(['class' => 'keep'])
        ->and($missing->type)->toBe(Resolver::TYPE)
        ->and(get_object_vars($missing->props))->toBe(['block' => 9, 'class' => 'keep']);
});

it('detaches block 1, and never asks the store for an instance without a block', function () {
    $reads = [];
    $log = [];
    $first = marked(1);
    resolver([1 => TWO_SECTIONS], $log, $reads)->detach($first, []);

    $none = marked(0);
    $noReads = [];
    resolver([0 => TWO_SECTIONS], $log, $noReads)->detach($none, []);

    expect($first->type)->toBe('fragment')
        ->and($reads)->toBe([1 => 1])
        ->and($none->type)->toBe(Resolver::TYPE)
        ->and($noReads)->toBe([])
        ->and($none->props)->toBe(['block' => 0, 'class' => 'keep']);
});

it('detaches every shape a block can have into rows', function (string $json, array $shape) {
    $node = marked(7);
    resolver([7 => $json])->detach($node, []);
    $types = static fn(array $nodes): array => array_map(static fn(object $n): string => $n->type, $nodes);

    expect($node->type)->toBe('fragment')
        ->and($types($node->children))->toBe($shape['rows'])
        ->and($types($node->children[0]->children ?? []))->toBe($shape['first row holds']);
})->with([
    'a row' => ['{"type":"row","children":[{"type":"column","children":[]}]}', ['rows' => ['row'], 'first row holds' => ['column']]],
    'a column' => ['{"type":"column","children":[{"type":"text"}]}', ['rows' => ['row'], 'first row holds' => ['column']]],
    'a section' => ['{"type":"section","children":[{"type":"row","children":[{"type":"column"}]},{"type":"row"}]}', ['rows' => ['row', 'row'], 'first row holds' => ['column']]],
    'a layout that holds a row and an element' => ['{"type":"layout","children":[{"type":"row","children":[{"type":"column"}]},{"type":"text"}]}', ['rows' => ['row', 'row'], 'first row holds' => ['column']]],
    'an empty layout' => ['{"type":"layout","children":[]}', ['rows' => [], 'first row holds' => []]],
]);

it('unwraps only the one marked section that the plugin added', function (string $json, array $types) {
    $node = instance(7);
    resolver([7 => $json])->inject($node, ['path' => []]);

    expect(array_map(static fn(object $n): string => $n->type, $node->children))->toBe($types);
})->with([
    'one section without the mark' => ['{"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"text"}]}]}]}]}', ['section']],
    'two sections, the first marked' => ['{"type":"layout","children":[{"type":"section","props":{"syncel_wrap":true},"children":[{"type":"row","children":[{"type":"column","children":[{"type":"text"}]}]}]},{"type":"section"}]}', ['section', 'section']],
    'a marked row, not a section' => ['{"type":"layout","children":[{"type":"row","props":{"syncel_wrap":true},"children":[{"type":"row","children":[{"type":"column","children":[{"type":"text"}]}]}]}]}', ['row']],
    'a marked section with two rows' => ['{"type":"layout","children":[{"type":"section","props":{"syncel_wrap":true},"children":[{"type":"row","children":[{"type":"column"}]},{"type":"row"}]}]}', ['section']],
    'a marked section whose row has two columns' => ['{"type":"layout","children":[{"type":"section","props":{"syncel_wrap":true},"children":[{"type":"row","children":[{"type":"column"},{"type":"column"}]}]}]}', ['section']],
    'a marked section whose row holds no column' => ['{"type":"layout","children":[{"type":"section","props":{"syncel_wrap":true},"children":[{"type":"row","children":[{"type":"text"}]}]}]}', ['section']],
]);
