# Synced Elements for YOOtheme Pro

**Status:** 0.1.0 — first release, **WordPress only**. Joomla arrives in 0.2.0.

| Works | Not yet |
|---|---|
| Synced Element builder element, Edit original, Appearance → Synced Elements screen ("Used in", new, import from the YOOtheme library, duplicate, trash), detach on save, cache purge | Joomla adapter · revisions link in the screen · WP-CLI command · section settings of an imported element preset (it renders with section spacing) |

Tested with WordPress 7.2 + YOOtheme Pro 5.0.58 on PHP 8.4.

Builder content stored **once** and placed on **many pages**. Edit it in one place and every page
changes. Dynamic content inside it (page title, fields, a parent multiple-items source) resolves
against the page it is placed on.

- A synced element (a *block*) is designed in the normal YOOtheme builder.
- A page holds only a reference: the **Synced Element** element (group *Yoolab*) and the block id.
  The block's content is added while the page renders; it is never copied into the page.

## Requirements

- YOOtheme Pro **5.0.58** or later (5.0.x), the latest stable release and the one tested; the
  plugin stays inactive on older versions (5.0.0–5.0.52 also have CVE-2026-102785).
- WordPress 6.4+. Joomla 5.4/6.x support arrives in 0.2.0.
- PHP 8.3+.

## Development

```sh
composer install
composer check            # pint, PHPStan (level 8, PHP 8.3 syntax), Pest
bin/build.sh all 0.0.0-dev  # reproducible zips + SHA256SUMS in dist/
pre-commit install        # gitleaks before every commit
```

The browser checks need YOOtheme Pro (commercial) in a local WordPress sandbox, so they run
locally only, never in CI.

## Licence

MIT, see [LICENSE](LICENSE) and [NOTICE](NOTICE).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with or
endorsed by YOOtheme GmbH.
