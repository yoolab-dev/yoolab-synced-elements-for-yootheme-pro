<?php

declare(strict_types=1);

/**
 * Every text of ours in every language: YOOtheme's JSON files, WordPress's .po and .mo, Joomla's .ini. A text added to the
 * source without its translations fails here.
 */

namespace YOOtheme {
    // YOOtheme's own interface, as far as Translations uses it.
    if (!interface_exists(Translator::class)) {
        interface Translator
        {
            public function getLocale(): string;

            public function addResource($resource, ?string $locale = null): self;
        }
    }
}

namespace {
    use SyncedElements\Texts;
    use SyncedElements\Translations;
    use YOOtheme\Translator;

    const TEXTS_ROOT = __DIR__ . '/../..';
    const TEXTS_DOMAIN = 'yoolab-synced-elements-for-yootheme-pro';
    const TEXTS_QUOTED = "'((?:[^'\\\\]|\\\\.)*+)'";

    // YOOtheme's own words: it translates them itself. In our files they would replace its texts everywhere.
    const TEXTS_OF_YOOTHEME = ['Content', 'Settings', 'CSS', 'Save', 'Cancel', 'Save in Library'];

    /** @return list<string> what the patterns find in the source files, a text in single quotes each time */
    function textsIn(array $files, string ...$patterns): array
    {
        $found = [];
        foreach ($files as $file) {
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, (string) file_get_contents($file), $match);
                array_push($found, ...array_merge(...array_slice($match, 1)));
            }
        }

        return array_values(array_unique(array_map(stripslashes(...), array_filter($found))));
    }

    /** @return list<string> every text shown through Texts or YOOtheme's translator */
    function ownTexts(): array
    {
        $module = TEXTS_ROOT . '/modules/syncel';

        return array_values(array_diff([...array_unique([
            'Pick a synced element',
            ...textsIn([$module . '/elements/syncel_block/element.php'], "/'(?:label|description|text)' => " . TEXTS_QUOTED . '/', "/'title' => " . TEXTS_QUOTED . ",\\s+'fields'/"),
            ...textsIn([$module . '/assets/convert.js'], '/\btranslate\(' . TEXTS_QUOTED . '/'),
            ...textsIn(
                [...(glob($module . '/src/*.php') ?: []), $module . '/elements/syncel_block/templates/template.php', TEXTS_ROOT . '/modules/syncel-joomla/src/JoomlaBlockStore.php'],
                '/(?:[tT]exts|locale\(\)\)\))->get\(' . TEXTS_QUOTED . '/',
            ),
        ])], TEXTS_OF_YOOTHEME));
    }

    /** @return array<string, string> a .po file: English => translation; a plural is two entries */
    function textsPo(string $file): array
    {
        $strings = [];
        foreach (explode("\n\n", (string) file_get_contents($file)) as $entry) {
            preg_match_all('/^msgid(?:_plural)? (".*")$/m', $entry, $english);
            preg_match_all('/^msgstr(?:\[\d\])? (".*")$/m', $entry, $texts);
            foreach ($english[1] as $i => $text) {
                $strings[json_decode($text)] = json_decode($texts[1][$i]);
            }
        }
        unset($strings['']); // the header

        return $strings;
    }

    /** @return array<string, string> a .mo file: a table of lengths and offsets for the English texts, one for the translations */
    function textsMo(string $file): array
    {
        $mo = (string) file_get_contents($file);
        $head = unpack('Vmagic/Vrevision/Vcount/Venglish/Vtexts', $mo) ?: [];
        $text = static function (int $table, int $i) use ($mo): array {
            $at = unpack('Vlength/Voffset', $mo, $table + 8 * $i) ?: ['length' => 0, 'offset' => 0];

            return explode("\0", substr($mo, $at['offset'], $at['length'])); // singular and plural
        };
        $strings = [];
        for ($i = 0; $i < $head['count']; $i++) {
            $strings = [...$strings, ...array_combine($text($head['english'], $i), $text($head['texts'], $i))];
        }
        unset($strings['']);

        return $strings;
    }

    /** @return list<string> placeholders and tags; numbered ones may change their order, the others may not */
    function textsShape(string $text): array
    {
        preg_match_all('/%\w+%|%(?:\d+\$)?[sd]|<[^>]+>/', $text, $match);
        if (preg_match('/%[sd]/', $text) !== 1) {
            sort($match[0]);
        }

        return $match[0];
    }

    /** @param array<string, string> $strings English => translation */
    function expectTranslated(array $strings): void
    {
        foreach ($strings as $english => $text) {
            expect(trim($text))->not->toBe('', (string) $english)->and(textsShape($text))->toBe(textsShape((string) $english), (string) $english);
        }
    }

    dataset('languages', ['pt_BR', 'es_ES', 'de_DE']);

    it('has every text of ours in every language, and no other', function (string $locale) {
        $strings = json_decode((string) file_get_contents(TEXTS_ROOT . "/modules/syncel/languages/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);

        expect(array_keys($strings))->toEqualCanonicalizing(ownTexts());
        expectTranslated($strings);
    })->with('languages');

    it('ships every WordPress text translated, in the file WordPress reads', function (string $locale) {
        $entry = TEXTS_ROOT . '/build/wordpress/' . TEXTS_DOMAIN . '.php';
        preg_match('/^ \* Description: (.+)$/m', (string) file_get_contents($entry), $description);
        $texts = textsIn(
            [$entry, ...(glob(TEXTS_ROOT . '/modules/syncel-wordpress/src/*.php') ?: [])],
            '/\b(?:esc_html__|esc_attr__|__|esc_html_e|_e)\(\s*' . TEXTS_QUOTED . '/',
            '/\b_n\(\s*' . TEXTS_QUOTED . ',\s*' . TEXTS_QUOTED . '/',
        );
        $strings = textsPo(TEXTS_ROOT . '/build/wordpress/languages/' . TEXTS_DOMAIN . "-{$locale}.po");
        $compiled = textsMo(TEXTS_ROOT . '/build/wordpress/languages/' . TEXTS_DOMAIN . "-{$locale}.mo");
        ksort($strings);
        ksort($compiled);

        expect(array_keys($strings))->toEqualCanonicalizing(array_values(array_unique([$description[1], ...$texts])))
            ->and($compiled)->toBe($strings); // else: msgfmt -c -o <name>.mo <name>.po
        expectTranslated($strings);
    })->with('languages');

    it('tells WordPress and Joomla where their files are', function () {
        expect((string) file_get_contents(TEXTS_ROOT . '/build/wordpress/' . TEXTS_DOMAIN . '.php'))
            ->toContain(' * Text Domain: ' . TEXTS_DOMAIN . "\n", " * Domain Path: /languages\n")
            ->and((string) file_get_contents(TEXTS_ROOT . '/build/joomla/syncel.xml'))->toContain('<folder>language</folder>');
    });

    it('has every Joomla text in every language', function (string $locale) {
        $read = static fn(string $file): array => parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
        $files = glob(TEXTS_ROOT . '/build/joomla/language/en-GB/*.ini') ?: [];
        $keys = [];

        foreach ($files as $file) {
            $english = $read($file);
            $strings = $read(str_replace('en-GB', str_replace('_', '-', $locale), $file));
            expect(array_keys($strings))->toBe(array_keys($english));
            expectTranslated(array_combine(array_values($english), array_values($strings)));
            $keys += $english;
        }

        // The manifest names only texts that exist; the installer's English fallback is the English file's text.
        preg_match_all('/PLG_SYSTEM_\w+/', (string) file_get_contents(TEXTS_ROOT . '/build/joomla/syncel.xml'), $manifest);
        expect(array_diff($manifest[0], array_keys($keys)))->toBe([]);
        preg_match_all('/->text\(' . TEXTS_QUOTED . ', ' . TEXTS_QUOTED . '/', (string) file_get_contents(TEXTS_ROOT . '/build/joomla/script.php'), $calls, PREG_SET_ORDER);
        expect($calls)->not->toBe([]);
        foreach ($calls as [, $key, $text]) {
            expect($keys['PLG_SYSTEM_SYNCEL_' . $key] ?? null)->toBe($text);
        }
    })->with('languages');

    it('picks the language file', function (string $locale, ?string $expected) {
        $file = Texts::file($locale);

        expect($file === null ? null : basename($file))->toBe($expected);
    })->with([
        ['pt_BR', 'pt_BR.json'],
        ['pt-BR', 'pt_BR.json'],
        ['pt_PT', 'pt_BR.json'],
        ['es_MX', 'es_ES.json'],
        ['de_AT', 'de_DE.json'],
        ['de_DE_formal', 'de_DE.json'],
        ['de', 'de_DE.json'],
        ['en_US', null],
        ['nl_NL', null],
        ['../pt', null],
        ['pt/../../pt_BR', null],
        ["pt_BR\n", null],
        ['PT', null],
        ['', null],
    ]);

    it('translates, fills in the values, and leaves the rest in English', function () {
        $texts = new Texts('pt-BR');

        expect($texts->get('Untitled'))->toBe('Sem título')
            ->and($texts->get('Library: %s', '100 %'))->toBe('Biblioteca: 100 %')
            ->and($texts->get('Not one of ours, 100 %'))->toBe('Not one of ours, 100 %')
            ->and(new Texts('en_GB')->get('Library: %s', 'A'))->toBe('Library: A');
    });

    it('gives YOOtheme our texts in its language, and never a missing or damaged file', function (string $locale, array $files) {
        $translator = new class ($locale) implements Translator {
            /** @var list<string> */
            public array $files = [];

            public function __construct(private readonly string $locale) {}

            public function getLocale(): string
            {
                return $this->locale;
            }

            public function addResource($resource, ?string $locale = null): self
            {
                $this->files[] = basename((string) $resource);

                return $this;
            }
        };
        new Translations($translator)->handle();

        expect($translator->files)->toBe($files);
    })->with([['pt_BR', ['pt_BR.json']], ['es_MX', ['es_ES.json']], ['nl_NL', []], ['en_US', []]]);

    it('prefers the exact region to another one of the same language', function (string $locale, string $expected) {
        $dir = sys_get_temp_dir() . '/texts-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("{$dir}/pt_BR.json", '{"One": "Um (Brasil)"}');
        file_put_contents("{$dir}/pt_PT.json", '{"One": "Um (Portugal)"}');

        try {
            expect(basename((string) Texts::file($locale, $dir)))->toBe("{$expected}.json")
                ->and(new Texts($locale, $dir)->get('One'))->toBe($expected === 'pt_PT' ? 'Um (Portugal)' : 'Um (Brasil)');
        } finally {
            array_map(unlink(...), glob("{$dir}/*.json") ?: []);
            rmdir($dir);
        }
    })->with([['pt_PT', 'pt_PT'], ['pt-PT', 'pt_PT'], ['pt_BR', 'pt_BR'], ['pt_AO', 'pt_BR']]);

    it('stays in English when the language file is damaged or the folder is gone', function () {
        $dir = sys_get_temp_dir() . '/texts-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("{$dir}/pt_BR.json", '{"One": "U');
        file_put_contents("{$dir}/es_ES.json", '"text"');
        file_put_contents("{$dir}/de_DE.json", '{"One": ["list"], "%d pages": "%d von %d Seiten"}');

        try {
            expect(Texts::file('pt_BR', $dir))->toBeNull()
                ->and(Texts::file('es_ES', $dir))->toBeNull()
                ->and(new Texts('pt_BR', $dir)->get('One'))->toBe('One')
                ->and(new Texts('de_DE', $dir)->get('One'))->toBe('One')
                // A translation with a placeholder too many: the English text, never an error.
                ->and(new Texts('de_DE', $dir)->get('%d pages', 3))->toBe('3 pages')
                ->and(new Texts('pt_BR', "{$dir}/gone")->get('%d pages', 3))->toBe('3 pages');
        } finally {
            array_map(unlink(...), glob("{$dir}/*.json") ?: []);
            rmdir($dir);
        }
    });
}
