<?php

declare(strict_types=1);

use SyncedElements\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'syncel');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toStartWith('GuardTest.php:');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes one line that a machine can read: the plugin, then the fields', function () {
    $line = 0;
    Guard::run('block store', function () use (&$line): never {
        $line = __LINE__ + 1;
        throw new RuntimeException(str_repeat('é', 200));
    });
    $written = rtrim((string) file_get_contents($this->log), "\n");
    $json = substr($written, (int) strpos($written, 'syncel {') + strlen('syncel '));

    expect($written)->toContain('syncel {"event":"failed"')
        ->and(json_decode($json, true))->toBe([
            'event' => 'failed',
            'level' => 'error',
            'where' => 'block store',
            'error' => RuntimeException::class,
            'message' => str_repeat('é', 150), // 300 bytes
            'at' => 'GuardTest.php:' . $line,
        ]);
});

it('keeps the slashes of a path and the rest of a message that is not UTF-8', function () {
    Guard::log('page', new LogicException("a/b \xff c"));
    $written = (string) file_get_contents($this->log);

    expect($written)->toContain('"message":"a/b \ufffd c"');
});
