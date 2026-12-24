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
