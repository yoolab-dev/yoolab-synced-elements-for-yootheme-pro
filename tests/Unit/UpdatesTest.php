<?php

declare(strict_types=1);

use SyncedElements\WordPress\Updates;

require_once dirname(__DIR__) . '/wordpress.php';

const REPO = 'https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro';
const PLUGIN = 'yoolab-synced-elements-for-yootheme-pro/yoolab-synced-elements-for-yootheme-pro.php';

/** @param array<string, mixed> $changes */
function feed(array $changes = []): string
{
    return (string) json_encode($changes + ['version' => '9.8.7', 'sha256' => hash('sha256', 'zip'), 'requires' => '6.7', 'requires_php' => '8.4', 'tested' => '7.2']);
}

beforeEach(function () {
    $GLOBALS['wp_test'] = ['response' => ['code' => 200, 'body' => feed()]];
    ini_set('error_log', '/dev/null');
    $this->updates = new Updates(PLUGIN, REPO, 'yoolab-synced-elements-for-yootheme-pro', 'Yoolab Synced Elements for YOOtheme Pro');
    $this->check = fn(): mixed => $this->updates->check(false, ['UpdateURI' => REPO], PLUGIN);
});

it('offers the release named in the update file', function () {
    expect(($this->check)())->toMatchArray([
        'version' => '9.8.7',
        'package' => REPO . '/releases/download/v9.8.7/yoolab-synced-elements-for-yootheme-pro-wordpress-9.8.7.zip',
        'requires_php' => '8.4',
    ]);
    [$url, $args] = $GLOBALS['wp_test']['requests'][0];
    expect($url)->toBe(REPO . '/releases/latest/download/yoolab-synced-elements-for-yootheme-pro-wordpress-update.json');
    expect($args['user-agent'])->toBe('Yoolab-Updates'); // no site address
});

it('never takes the download address from the update file', function () {
    $GLOBALS['wp_test']['response']['body'] = feed(['package' => 'https://evil.example/x.zip', 'url' => 'https://evil.example/']);
    $update = ($this->check)();
    expect($update['package'])->toStartWith(REPO . '/releases/download/')->and($update['url'])->toStartWith(REPO);
});

it('says nothing when the update file cannot be trusted', function (mixed $response) {
    $GLOBALS['wp_test']['response'] = $response;
    expect(($this->check)())->toBeFalse();
})->with([
    'network error' => [new WP_Error('http')],
    'not found' => [['code' => 404, 'body' => feed()]],
    'not JSON' => [['code' => 200, 'body' => '<html>']],
    'a path in the version' => [['code' => 200, 'body' => feed(['version' => '1.0.0/../../x'])]],
    'a line break after the version' => [['code' => 200, 'body' => feed(['version' => "1.0.0\n"])]],
    'no checksum' => [['code' => 200, 'body' => feed(['sha256' => ''])]],
    'no PHP requirement' => [['code' => 200, 'body' => feed(['requires_php' => null])]],
]);

it('leaves other plugins on the same host alone', function () {
    expect($this->updates->check(['version' => '1'], ['UpdateURI' => 'https://github.com/other/plugin'], 'other/other.php'))->toBe(['version' => '1']);
    expect($GLOBALS['wp_test'])->not->toHaveKey('requests');
});

describe('download', function () {
    beforeEach(function () {
        $this->package = REPO . '/releases/download/v9.8.7/yoolab-synced-elements-for-yootheme-pro-wordpress-9.8.7.zip';
        $this->file = (string) tempnam(sys_get_temp_dir(), 'syncel');
        $GLOBALS['wp_test']['download'] = $this->file;
        $GLOBALS['wp_test']['transient'] = (object) ['response' => [PLUGIN => (object) ['new_version' => '9.8.7', 'package' => $this->package, 'sha256' => hash('sha256', 'zip')]]];
    });
    afterEach(fn() => is_file($this->file) && unlink($this->file));

    it('hands over a zip that matches its checksum', function () {
        file_put_contents($this->file, 'zip');
        expect($this->updates->download(false, $this->package))->toBe($this->file);
        expect($GLOBALS['wp_test']['agent'])->toBe('Yoolab-Updates');
        expect($GLOBALS['wp_test']['filters'])->not->toHaveKey('http_headers_useragent');
    });

    it('refuses and deletes any other zip', function (?string $sha256) {
        file_put_contents($this->file, 'changed');
        $GLOBALS['wp_test']['transient']->response[PLUGIN]->sha256 = $sha256;
        expect($this->updates->download(false, $this->package))->toBeInstanceOf(WP_Error::class);
        expect(is_file($this->file))->toBeFalse();
    })->with(['wrong checksum' => [hash('sha256', 'zip')], 'empty checksum' => [''], 'none' => [null]]);

    it('leaves other packages and an earlier answer alone', function () {
        expect($this->updates->download(false, 'https://downloads.wordpress.org/plugin/x.zip'))->toBeFalse();
        expect($this->updates->download('/tmp/other.zip', $this->package))->toBe('/tmp/other.zip');
    });
});

it('answers the details window only for its own name', function () {
    $own = (object) ['slug' => 'yoolab-synced-elements-for-yootheme-pro'];
    expect($this->updates->details(false, 'plugin_information', $own))->toBeObject();
    expect($this->updates->details(false, 'plugin_information', (object) ['slug' => 'syncel']))->toBeFalse();
    expect($this->updates->details(false, 'query_plugins', $own))->toBeFalse();
});
