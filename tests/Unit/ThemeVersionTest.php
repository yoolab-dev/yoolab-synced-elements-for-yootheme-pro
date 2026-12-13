<?php

declare(strict_types=1);

use SyncedElements\ThemeVersion;

it('accepts only YOOtheme Pro 5.0.58 and later', function (mixed $version, bool $ok) {
    expect(ThemeVersion::supported($version))->toBe($ok);
})->with([
    'minimum' => ['5.0.58', true],
    'later patch' => ['5.0.59', true],
    'below the minimum' => ['5.0.57', false],
    'first CVE fix, below the minimum' => ['5.0.53', false],
    'next minor' => ['5.1.0', true],
    'vulnerable' => ['5.0.52', false],
    'pre-release of the minimum' => ['5.0.58-beta.1', false],
    'unknown' => [null, false],
    'malformed' => ['latest', false],
]);

it('logs a safe version string only', function () {
    expect(ThemeVersion::logLine('5.0.52'))->toBe('event=syncel.unsupported_yootheme level=WARN version=5.0.52 minimum=5.0.58')
        ->and(ThemeVersion::logLine("5.0<script>"))->toContain('version=unknown');
});
