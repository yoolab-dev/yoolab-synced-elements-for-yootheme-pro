# Yoolab Synced Elements for YOOtheme Pro

**Status:** 0.2.0 released for WordPress. Joomla support is ready on this branch and ships in 0.3.0.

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
- WordPress 6.4+, or Joomla 5.4.12+ / 6.2.2+.
- PHP 8.3+.

## Development

```sh
composer install
composer check            # pint, PHPStan (level 8, PHP 8.3 syntax), Pest
bin/build.sh all 0.0.0-dev  # reproducible zips + SHA256SUMS in dist/
pre-commit install        # gitleaks before every commit
```

The checks on a real site need YOOtheme Pro (commercial), so they run locally only, never in CI:
[`tests/integration`](tests/integration/README.md) (WordPress) and `tests/e2e/joomla.py` (Joomla,
usage in the file).

## Licence

MIT, see [LICENSE](LICENSE) and [NOTICE](NOTICE). The Joomla package is distributed under
GPL-2.0-or-later, as the Joomla Extensions Directory requires.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with or
endorsed by YOOtheme GmbH.
