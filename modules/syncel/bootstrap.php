<?php

declare(strict_types=1);

namespace SyncedElements;

defined('_JEXEC') || defined('ABSPATH') || exit();

use YOOtheme\Builder;
use YOOtheme\Path;

return [
    'services' => [
        // BlockStore comes from the CMS adapter (syncel-wordpress, syncel-joomla).
        Resolver::class => fn(BlockStore $store, Builder $builder): Resolver => new Resolver(
            $store,
            static fn(string $json): ?object => $builder->load($json),
            static function (string $line): void {
                error_log($line); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- structured WARN line, once per block and request
            },
        ),
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
            // Render context only: the stored page keeps the wrapper (spike S1, SectionUnwrap).
            $builder->addTransform('render', static function (object $node, array $params = []): void {
                Guard::run('section', static fn() => SectionUnwrap::apply($node));
            });
        },
    ],
];
