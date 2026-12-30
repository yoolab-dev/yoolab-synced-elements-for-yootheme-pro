# Yoolab Synced Elements for YOOtheme Pro

**Status:** 0.4.0, for WordPress and Joomla.

| Works | Not yet |
|---|---|
| Synced Element builder element, Edit original, library screen in Appearance → Synced Elements (WordPress) or Components → Synced Elements (Joomla) ("Used in", new, import from the YOOtheme library, duplicate, trash), detach on save, cache purge, convert a section or element inside the builder | converting rows and columns (YOOtheme has no "Save in Library" icon there) · revisions link in the screen · WP-CLI command |

Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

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
- WordPress 6.7+, or Joomla 5.4.12+ / 6.2.2+.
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
composer install
composer check               # Pint, PHPStan (level 10, PHP 8.4 syntax), Pest
bin/build.sh all 0.4.0       # dist/: both zips, their update files and SBOMs, SHA256SUMS; attach all of it to every
                             # release; reproducible: same commit, same bytes
pre-commit install           # gitleaks before every commit
tests/e2e/lab/setup.sh       # once: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro (commercial, so never in CI)
tests/e2e/run.sh             # over HTTP and in the builder, on the three sites at once; BROWSER=firefox: another browser
python3 tests/e2e/faults.py all     # the plugin broken in every way (or one site: wordpress, joomla, joomla54)
VERSION=0.4.0 tests/e2e/upgrade.sh  # over the last release, then an update offered and installed by the CMS
```

Before saying a new YOOtheme version is supported, run `tests/e2e/run.sh` on it: "Convert to synced element" uses builder
internals that are not a public API. If they change, the script turns itself off and "Save in Library" stays as it is.

## Licence

MIT, see [LICENSE](LICENSE) and [NOTICE](NOTICE). The Joomla package is distributed under
GPL-2.0-or-later, as the Joomla Extensions Directory requires.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with or
endorsed by YOOtheme GmbH.
