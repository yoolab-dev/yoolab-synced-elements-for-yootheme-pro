<?php

declare(strict_types=1);

use SyncedElements\ThemeVersion;

it('accepts only YOOtheme Pro 5.0.60 and later', function (mixed $version, bool $ok) {
    expect(ThemeVersion::supported($version))->toBe($ok);
})->with([
    'minimum' => ['5.0.60', true],
    'later patch' => ['5.0.61', true],
    'below the minimum, CVE-2026-154967' => ['5.0.59', false],
    'minimum of 0.1.0' => ['5.0.58', false],
    'next minor' => ['5.1.0', true],
    'CVE-2026-102785' => ['5.0.52', false],
    'pre-release of the minimum' => ['5.0.60-beta.1', false],
    'unknown' => [null, false],
    'malformed' => ['latest', false],
]);

it('logs a safe version string only', function () {
    expect(ThemeVersion::logLine('5.0.52'))->toBe('event=syncel.unsupported_yootheme level=WARN version=5.0.52 minimum=5.0.60')
        ->and(ThemeVersion::logLine("5.0<script>"))->toContain('version=unknown');
});

test('reads the version of a Joomla template manifest', function () {
    $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<extension type=\"template\">\n    <name>yootheme</name>\n    <version>5.0.60</version>\n</extension>";

    expect(ThemeVersion::fromManifest($xml))->toBe('5.0.60')
        ->and(ThemeVersion::fromManifest('<extension></extension>'))->toBeNull()
        ->and(ThemeVersion::fromManifest(false))->toBeNull();
});
