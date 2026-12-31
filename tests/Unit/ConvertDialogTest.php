<?php

declare(strict_types=1);

// The dialog of assets/convert.js in the builder. A browser reads it in tests/e2e/builder.sh (B2); this holds the two
// ends of its name together without one.

it('names the dialog after its own heading', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 2) . '/modules/syncel/assets/convert.js');

    expect(preg_match('/<h2 id="([\w-]+)" class="uk-modal-title">/', $script, $heading))->toBe(1)
        ->and(preg_match("/setAttribute\('aria-labelledby', '([\w-]+)'\)/", $script, $name))->toBe(1)
        ->and($name[1] ?? '')->toBe($heading[1] ?? null);
});
