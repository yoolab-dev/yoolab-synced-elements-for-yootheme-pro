<?php

declare(strict_types=1);

/**
 * Which sites the Joomla installer lets in, and which the update file reaches: the two must name the same lines.
 * Joomla's version is a constant, so each site is a PHP process of its own, with the two Joomla types the script names.
 *
 * @return array{0: bool, 1: list<array{0: string, 1: string}>} what preflight() answered, and the messages it left
 */
function joomlaInstaller(string $joomla, string $type = 'install', string $language = ''): array
{
    $code = <<<'PHP'
        namespace Joomla\CMS\Installer {
            class InstallerAdapter {}
            interface InstallerScriptInterface {}
        }
        namespace Joomla\CMS {
            class Factory
            {
                public static array $messages = [];
                public static function getApplication(): object
                {
                    return new class () {
                        public function enqueueMessage(string $message, string $type): void
                        {
                            Factory::$messages[] = [$type, $message];
                        }
                    };
                }
            }
        }
        namespace Joomla\CMS\Language {
            class Text
            {
                /** Joomla gives the key back when no language file has it. */
                public static function _(string $key): string
                {
                    return ($GLOBALS['argv'][4] !== '' ? parse_ini_file($GLOBALS['argv'][4], false, INI_SCANNER_RAW) : [])[$key] ?? $key;
                }
            }
        }
        namespace {
            define('_JEXEC', 1);
            define('JVERSION', $argv[1]);
            $script = require $argv[3];
            echo json_encode([$script->preflight($argv[2], new Joomla\CMS\Installer\InstallerAdapter()), Joomla\CMS\Factory::$messages]);
        }
        PHP;
    $script = dirname(__DIR__, 2) . '/build/joomla/script.php';
    $texts = $language === '' ? '' : dirname($script) . "/language/{$language}/plg_system_syncel.sys.ini";
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg($joomla) . ' ' . escapeshellarg($type) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($texts), $output);

    /** @var array{0: bool, 1: list<array{0: string, 1: string}>} */
    return json_decode(implode('', $output), true, flags: JSON_THROW_ON_ERROR);
}

it('lets in the latest patch of every maintained line, and anything newer', function (string $joomla) {
    expect(joomlaInstaller($joomla))->toBe([true, []]);
})->with(['5.4.12', '5.4.13', '6.2.2', '6.2.3-rc1', '6.3.0', '7.0.0']);

it('refuses a site below the minimum of its own line, and says what it runs and what it needs', function (string $joomla, string $needed) {
    expect(joomlaInstaller($joomla))->toBe([false, [
        ['error', "Yoolab Synced Elements for YOOtheme Pro needs Joomla {$needed} or newer (this site runs {$joomla}). Nothing was installed."],
    ]]);
})->with([
    'one patch below, line 5' => ['5.4.11', '5.4.12'],
    'one patch below, line 6' => ['6.2.1', '6.2.2'],
    ['5.3.4', '5.4.12'], ['6.2.2-rc1', '6.2.2'], ['6.1.4', '6.2.2'], ['6.0.0', '6.2.2'],
    'a line that Joomla dropped' => ['4.4.14', '5.4.12'],
]);

it('says so in the administrator\'s language', function (string $language, string $message) {
    expect(joomlaInstaller('5.4.11', 'install', $language)[1])->toBe([['error', $message]]);
})->with([
    ['en-GB', 'Yoolab Synced Elements for YOOtheme Pro needs Joomla 5.4.12 or newer (this site runs 5.4.11). Nothing was installed.'],
    ['pt-BR', 'O Yoolab Synced Elements for YOOtheme Pro requer Joomla 5.4.12 ou mais recente (este site usa 5.4.11). Nada foi instalado.'],
    ['es-ES', 'Yoolab Synced Elements for YOOtheme Pro requiere Joomla 5.4.12 o posterior (este sitio usa 5.4.11). No se ha instalado nada.'],
    ['de-DE', 'Yoolab Synced Elements for YOOtheme Pro benötigt Joomla 5.4.12 oder neuer (auf dieser Website läuft 5.4.11). Es wurde nichts installiert.'],
]);

it('refuses an update like an installation, and never stands in the way of an uninstall', function () {
    expect(joomlaInstaller('5.4.11', 'update')[0])->toBeFalse();
    expect(joomlaInstaller('5.4.11', 'uninstall'))->toBe([true, []]);
});

it('is offered by the update file on the maintained lines, and on no other', function () {
    preg_match('/<targetplatform name="joomla" version="([^"]+)"/', (string) file_get_contents(dirname(__DIR__, 2) . '/bin/build.sh'), $feed);
    expect($feed[1] ?? null)->toBe('(5\.4|6\.[2-9])\.'); // one form in every Yoolab plugin
    // Joomla's own test: the pattern must match the start of the site's version (Updater\Adapter\ExtensionAdapter).
    $offered = static fn(string $joomla): bool => preg_match('/^' . $feed[1] . '/', $joomla) === 1;

    foreach (['5.4.12', '5.4.20', '6.2.2', '6.3.0', '6.4.5'] as $joomla) {
        expect($offered($joomla))->toBeTrue("offered on {$joomla}");
    }
    // 7.0.0: the installer lets a new line in, the update file waits until a release was tested there.
    // 6.0 and 6.1 are lines Joomla no longer maintains; "5.40" and "6.20" would be other lines than 5.4 and 6.2.
    foreach (['4.4.14', '5.3.9', '5.40.0', '6.0.4', '6.1.4', '6.20.0', '7.0.0', '16.2.0'] as $joomla) {
        expect($offered($joomla))->toBeFalse("not offered on {$joomla}");
    }
});
