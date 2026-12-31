<?php

declare(strict_types=1);

/**
 * WordPress itself refuses to activate or update a plugin on a site below "Requires at least" of its header, so the
 * header is the check. The readme, the README and the update file must name the same version.
 */
it('names one WordPress minimum: in the header, the readme and the README', function () {
    $root = dirname(__DIR__, 2);
    preg_match('/^ \* Requires at least: (\S+)$/m', (string) file_get_contents($root . '/build/wordpress/yoolab-synced-elements-for-yootheme-pro.php'), $header);
    preg_match('/^Requires at least: (\S+)$/m', (string) file_get_contents($root . '/build/wordpress/readme.txt'), $readme);
    preg_match('/^- WordPress (\S+)\+, or Joomla/m', (string) file_get_contents($root . '/README.md'), $docs);

    expect([$header[1] ?? null, $readme[1] ?? null, $docs[1] ?? null])->toBe(['7.2', '7.2', '7.2']);
});

it('gives the update file the minimum of the header, never a number of its own', function () {
    $build = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/build.sh');

    expect($build)->toContain('--arg requires "$(header \'Requires at least\')"');
    expect(preg_match_all('/Requires at least/', $build))->toBe(1);
});

it('says it was tested up to a WordPress that is not below the minimum', function () {
    $root = dirname(__DIR__, 2);
    preg_match('/^Tested up to: (\S+)$/m', (string) file_get_contents($root . '/build/wordpress/readme.txt'), $readme);
    preg_match('/^wp_tested="([^"]+)"/m', (string) file_get_contents($root . '/bin/build.sh'), $feed);

    expect($readme[1] ?? null)->toBe($feed[1] ?? '')->and(version_compare($readme[1] ?? '0', '7.2', '>='))->toBeTrue();
});
