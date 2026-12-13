<?php

declare(strict_types=1);

namespace SyncedElements;

use YOOtheme\Builder;
use YOOtheme\Path;

return [
    'services' => [
        // BlockStore comes from the CMS adapter (syncel-wordpress, syncel-joomla).
        Resolver::class => fn(BlockStore $store, Builder $builder): Resolver => new Resolver(
            $store,
            static fn(string $json): ?object => $builder->load($json),
            static function (string $line): void {
                error_log($line);
            },
        ),
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
        },
    ],
];
