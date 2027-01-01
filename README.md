# Yoolab Synced Elements for YOOtheme Pro

**Status:** 0.4.2, for WordPress and Joomla.

**Website:** [yoolab.dev/plugins/synced-elements](https://yoolab.dev/plugins/synced-elements/) · **Guide:** [yoolab.dev/docs/synced-elements](https://yoolab.dev/docs/synced-elements/)

| Works | Not yet |
|---|---|
| Synced Element builder element, Edit original, library screen in Appearance → Synced Elements (WordPress) or Components → Synced Elements (Joomla) ("Used in", new, import from the YOOtheme library, duplicate, trash), detach on save, cache purge, convert a section or element inside the builder | converting rows and columns (YOOtheme has no "Save in Library" icon there) · revisions link in the screen · WP-CLI command |

Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12, each on PHP 8.4, and once more on the
newest PHP: WordPress on PHP 8.6, Joomla 6 on PHP 8.5.

Builder content stored **once** and placed on **many pages**. Edit it in one place and every page
changes. Dynamic content inside it (page title, fields, a parent multiple-items source) resolves
against the page it is placed on.

- A synced element (a *block*) is designed in the normal YOOtheme builder.
- A page holds only a reference: the **Synced Element** element (group *Yoolab*) and the block id.
  The block's content is added while the page renders; it is never copied into the page.
- A block is a private post on WordPress and an unpublished article (category *Synced Elements*) on
  Joomla, so it never shows up by itself in lists, search or feeds. Uninstalling keeps the blocks.

## Requirements

- YOOtheme Pro **5.0.60** or later (5.0.x). Older versions let anyone run code on the server
  (CVE-2026-154967), so the plugin stays off there: synced elements are hidden, nothing is deleted.
- WordPress 7.2+, or Joomla 5.4.12+ / 6.2.2+.
- PHP 8.4+.

## Install and update

Download the zip for your CMS from the
[latest release](https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro/releases/latest) and install it like
any plugin. On Joomla, enable "System - Yoolab Synced Elements for YOOtheme Pro" afterwards.

- **WordPress** shows new versions on the plugins screen from 0.4.0 on, with "update now" and automatic updates (off until
  you turn them on). Coming from 0.3.0 or older, upload the new zip over the old one once. Synced elements and pages are kept.
- **Joomla** offers new versions in the extension manager.
- Neither CMS installs a file that does not match the checksum of the release. Check a download yourself: `SHA256SUMS`, or
  `gh attestation verify <file> --repo yoolab-dev/yoolab-synced-elements-for-yootheme-pro` (from 0.4.0).

**When the plugin breaks** (an update that stopped halfway, an error in its code), your pages go on without the synced
elements, and the builder saves pages as usual: they keep the reference, so everything is back when the plugin works again.
The PHP error log names the fault, and WordPress says on the dashboard when the plugin could not start.

## Development

```sh
composer install             # dev tools from composer.lock (Pint, PHPStan, Pest)
npm ci                       # axe-core for the browser checks (package-lock.json)
composer check               # Pint, PHPStan (level 10, PHP 8.4 syntax), Pest; a deprecation or a notice fails the
                             # unit tests, on every PHP
composer mutate              # do the unit tests notice a wrong core? About 15 seconds, see below
bin/build.sh all 0.4.2       # dist/: both zips, their update files and SBOMs, SHA256SUMS; attach all of it to every
                             # release; reproducible: same commit, same bytes
pre-commit install           # gitleaks before every commit
tests/e2e/lab/setup.sh       # once: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro (commercial, so never in CI),
                             # and WordPress and Joomla 6 once more on the newest PHP (8.6 and 8.5)
tests/e2e/run.sh             # over HTTP, in the builder, the keyboard and axe-core, on the five sites at once; PHP must
                             # report nothing about the plugin; BROWSER=firefox: another browser
python3 tests/e2e/faults.py all     # the plugin broken in every way, on the five sites (or one: wordpress, joomla54…)
VERSION=0.4.2 tests/e2e/upgrade.sh  # over the last release: refused one patch below each minimum, then installed, then
                                    # an update offered and installed by the CMS
python3 tests/e2e/works.py wordpress address   # after "prepare": two pages with a synced element, for a load test
```

Before saying a new YOOtheme version is supported, run `tests/e2e/run.sh` on it: "Convert to synced element" uses builder
internals that are not a public API. If they change, the script turns itself off and "Save in Library" stays as it is.

**Static analysis.** PHPStan checks the code against the CMSs' own code, and a call to a function they have deprecated
fails the check (`phpstan/phpstan-deprecation-rules`). Signatures written by hand exist only for YOOtheme Pro, which is
proprietary (`stubs/yootheme.stub`), for the few classes of Joomla's components that the plugin calls, and for constants
that each site sets itself.

- **WordPress:** `php-stubs/wordpress-stubs`, generated from WordPress's code. Its version is the WordPress version.
- **Joomla:** `composer analyse` first runs `bin/joomla-source.sh`, which downloads the official packages once (refused
  unless their SHA-256 is the one pinned in the script) and keeps their `libraries/` in `vendor/joomla-cms/`. The Joomla
  code is checked twice: against the newest line (`phpstan.neon`) and against the oldest one supported
  (`phpstan.joomla5.neon`), so an API that only one of them has is found.
- **At a release:** `composer require --dev php-stubs/wordpress-stubs:<the WordPress version>`, and the version and
  checksum of each Joomla line at the top of `bin/joomla-source.sh`, which says where Joomla publishes them. That
  script, the mutation runner and the tests of the update notice are the same files in every Yoolab plugin, generated
  from one source.

**Languages.** English is the source and the fallback; Brazilian Portuguese, Spanish and German ship with the plugin.
The builder and the texts both CMSs share are in `modules/syncel/languages/<locale>.json` (the English text is the key),
what only WordPress shows in `build/wordpress/languages/` (after a change: `msgfmt -c -o <name>.mo <name>.po`), what only
Joomla shows in `build/joomla/language/`. `tests/Unit/TextsTest.php` fails when a text lacks a translation.

**Minimums.** WordPress reads its minimum from the plugin header; on Joomla the installer script holds each line to its
own (5.4.12, 6.2.2), and the update file is offered to those lines only. Unit tests hold the header, the readme, this
README and the update file together (`tests/Unit/WordpressMinimumTest.php`, `JoomlaMinimumTest.php`), and the upgrade
test proves each refusal on a real site, one patch below.

**Accessibility.** For visitors the plugin adds one element, a `<div>` around the stored content. `tests/e2e/run.sh`
therefore compares two pages with the same content, once placed directly and once through synced elements: the same
text and headings in the same order, the same stops of the Tab key with the same focus outline, the same answer to
Enter, and the same findings of axe-core, at desktop and at phone width, in Chrome, Firefox and WebKit. What axe finds
on both pages is the theme's or the content's and is printed as a note. In the builder, the dialog behind "Save in
Library" is used with the keyboard alone and checked with axe-core. Known there, and printed in every run:
`color-contrast`, the customizer's own colours, as in YOOtheme's dialogs. The icon that opens the dialog is YOOtheme's
and shows on hover only.

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 600 changes. The score is the share the tests noticed:
94 % today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test
that would notice it going wrong; the run names each change that got through. How to read it, and which ones are known
to stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and CI runs
it in its own job.

**A run that proves nothing.** When a Docker network comes or goes on the machine, Chrome gives up the requests that
still wait for a connection. A browser suite that lost a request to the lab this way ends as *void* and `run.sh` runs
it again, three times at most; no other failure is repeated.

## Licence

MIT, see [LICENSE](LICENSE) and [NOTICE](NOTICE). The Joomla package is distributed under
GPL-2.0-or-later, as the Joomla Extensions Directory requires.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with or
endorsed by YOOtheme GmbH.
