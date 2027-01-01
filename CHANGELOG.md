# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German.** The screen Synced Elements, the element's settings, the "Save" dialog of
  the builder, the notes in the preview and every notice now appear in the administrator's language, on WordPress and on
  Joomla, the installer's messages included. Other regions of these languages (Portugal, Mexico, Austria) get the same
  texts in the builder and on WordPress, and every other language stays in English.

### Changed

- The copy of a synced element and its "(copy)" are named in the language of whoever makes it. Existing names stay.

## [0.4.2] - 2027-01-01

### Fixed

- **Large sites: a synced element on thousands of pages no longer uses up PHP's memory.** To find the pages that show
  an element, the plugin loaded all of them at once, content included. With 5,000 pages of 30 KB and the usual memory
  limits:
  - **Joomla:** saving the element in the builder ended with an error 500, and the library screen did not open.
  - **WordPress:** the library screen did not open. The element was saved, but the page caches were not emptied, so
    visitors could go on seeing the old version, and nothing said so.
- **WordPress:** "Reindex" reads the pages in small groups and writes each group at once: 2 seconds for 5,000 pages.
  It could reach PHP's limit of 30 seconds and stop halfway.

### Changed

- "Used in" names 20 pages for each element, and says how many more there are. The question before an element goes to
  the trash names 100.
- Development: a test with one element on 5,000 pages, on every site of the lab.
- Development: the browsers and the upgrade test can run at the same time, each on its own copy of the lab (`LANE=<n>`).

## [0.4.1] - 2026-12-31

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7): only the newest WordPress version is supported from now on. A
  site below it keeps the version it has and gets no more updates of this plugin, security fixes included, until
  WordPress is updated. Joomla (5.4.12 on Joomla 5, 6.2.2 on Joomla 6) and PHP 8.4 stay.
- **Joomla:** the update is no longer offered to a site on Joomla 6.0 or 6.1, lines Joomla no longer maintains; such a
  site was offered it and then refused by the installer.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Where a CMS promises less than those signatures did,
  the code now checks what it gets. Nothing changes on your site.
- Development: the browser checks now compare the same content placed directly and shown through synced elements, with
  the keyboard and axe-core, in Chrome, Firefox and WebKit: the plugin may add its one `<div>` and nothing else, no
  finding, no other stop of the Tab key, no other order of headings. The dialog in the builder is used with the
  keyboard alone.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 600 small faults into the core
  and the update notice, one at a time, and fails when the tests notice fewer than 94 % of them. The first run found
  gaps, now closed with tests: containers around a synced element could have counted as nesting, and a stored section
  could have got a second section around it.
- Development: a deprecation or a notice now fails the unit tests on every PHP, not only on the newest one. The test
  lab has two more sites, WordPress on PHP 8.6 and Joomla 6 on PHP 8.5; the browser checks and the fault test run on
  all five and fail when PHP reports anything about the plugin. The lab's images and the one of the mutation run get
  their updates like every other dependency.
- Development: the upgrade test proves the refusal of each CMS one patch below its minimum (WordPress 7.1.9, Joomla
  5.4.11 and 6.2.1). The Joomla minimums themselves, 5.4.12 and 6.2.2, are as in 0.4.0.
- Development: a browser run in which Chrome dropped a request, because a Docker network came or went on the machine,
  counts as void and is repeated, three times at most.

### Fixed

- **Builder:** the dialog behind "Save in Library", where an element goes to the library or becomes a synced element,
  has a name for screen readers now. They said "dialog" and not which one.

## [0.4.0] - 2026-12-30

**This version needs PHP 8.4 or newer.** On Joomla, look under *System → System Information*; on WordPress, under
*Tools → Site Health → Info → Server*. With PHP 8.3, ask your host to switch the site to 8.4 first. Until then your site
stays on 0.3.0, which keeps working but gets no more updates, security fixes included.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.3.0 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format) and a signed record of how it was built.

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **PHP 8.4 or newer is required** (it was 8.3). Neither CMS installs this version on an older PHP.
- **A fault in the plugin never takes a page or a save down.** After an interrupted update or an error in its code, pages
  show everything but the synced elements and keep their references, so all of it is back once the plugin works again.
  "Detach on save" keeps the reference when the copy cannot be made.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Fixed

- **WordPress:** the message after "Convert to synced element" no longer calls the new synced element "Private: …".

## [0.3.0] - 2026-12-24

Adds Joomla. Tested with Joomla 6.2.2 and 5.4.12 and with WordPress 7.2, each with YOOtheme Pro
5.0.60. Upgrading on WordPress keeps the blocks, the pages and the settings.

### Added

- **Joomla support** (5.4.12 or later, 6.2.2 or later), with the same features as on WordPress: the
  *Synced Element* element, *Edit original*, *Convert to synced element* in the builder, detach, and
  a library screen in **Components → Synced Elements**.
- On Joomla a synced element is an **unpublished article** in its own category. Restricting access
  is not enough there: with "Show Unauthorised Links" on, visitors can read the title and text of
  restricted articles in lists and feeds. The screen warns when somebody publishes one.
- On Joomla, a changed synced element clears the page and content caches and fires
  `onSyncelBlockChanged` (arguments `block` and `articles`).
- The Joomla package is distributed under GPL-2.0-or-later, as the Joomla Extensions Directory
  requires; the source code and the WordPress package stay MIT.

### Changed

- The notice for an unavailable synced element no longer says "not published", which is the normal
  state on Joomla.

## [0.2.0] - 2026-12-24

WordPress only; Joomla support moves to 0.3.0. Tested with WordPress 7.2 + YOOtheme Pro 5.0.60 on
PHP 8.4.

**Upgrading from 0.1.0:** the plugin folder changed, so WordPress sees a new plugin. Deactivate and
delete the old one, install this one, then open Appearance → Synced Elements once to rebuild the
"Used in" index. Blocks and the pages using them are kept.

### Added

- *Convert to synced element* inside the builder: the "Save in Library" icon of a section or an
  element now asks whether to save a copy in the library or to store it once as a synced element
  and leave a reference in its place. For users with the `edit_theme_options` capability.

### Changed

- **Needs YOOtheme Pro 5.0.60** (was 5.0.58): older versions let anyone run code on the server
  (CVE-2026-154967). On an older version the plugin turns itself off, so synced elements are hidden
  until YOOtheme Pro is updated; nothing is deleted.
- Renamed to *Yoolab Synced Elements for YOOtheme Pro*; plugin folder and text domain are now
  `yoolab-synced-elements-for-yootheme-pro`, and the release file starts with that name.
- The repository is now `yoolab-dev/yoolab-synced-elements-for-yootheme-pro`; old links redirect.

### Fixed

- An imported element preset renders as that element, without a section inside the column. Presets
  imported with 0.1.0 keep their old look; import them again to change it.
- The same commit now gives the same zip, whatever branch or tag it is built from.

## [0.1.0] - 2026-12-13

First release, WordPress only (Joomla support arrives in 0.2.0). Tested with WordPress 7.2 +
YOOtheme Pro 5.0.58 on PHP 8.4 (minimum YOOtheme Pro 5.0.58). The plugin folder is
`synced-elements`. Passes the WordPress Plugin Check (2.2.0) with no errors or warnings.

### Added

- *Synced Element* builder element (group Yoolab): shows a block stored once, with dynamic
  content resolved against the page it is placed on. Blocks are picked by name in a select.
- *Edit original*: in the customizer preview, opens the block in its own builder; closing it
  returns to the page's builder. Shown only to users who may edit the block.
- WordPress block store: private post type `syncel_block`, revisions, edited in the YOOtheme
  builder like a page. Only blocks of that type and in status private or publish render.
- Guards: a block inside itself, nesting deeper than 5 levels and missing blocks render nothing
  for visitors and show a notice in the customizer; one structured WARN line per request.
- Appearance → Synced Elements: every block with where it is used (pages, builder templates,
  library entries, other blocks); create a block, import one from the YOOtheme library,
  duplicate, move to the trash after a confirmation that lists its uses, rebuild the index.
- "Used in" index: one post meta row per placed block, written on save; existing posts are
  indexed on the first visit of the screen. Uninstall removes the index and keeps the blocks.
- Detach: tick "Detach on save" on an instance; the save replaces it with a Sublayout holding a
  copy of the block's rows, and the page stops following the block (reload the builder to edit
  the copy).
- Cache purge: saving, trashing or restoring a block cleans the post cache of every page using
  it (also through blocks placed in blocks), purges LiteSpeed Cache, WP Rocket, W3 Total Cache
  and WP Super Cache when active, and fires `syncel/block_changed` once per block and request.
- A block restored from the trash keeps its previous status instead of becoming a draft.
- Refuses to run below YOOtheme Pro 5.0.58, the latest stable release and the only one tested
  (this also excludes CVE-2026-102785), with an admin notice.

### Security

- A page renders at most 200 synced elements per request and writes at most 20 WARN lines, so a
  hand-written layout with thousands of references cannot exhaust the server or flood the log.
- Trash and duplicate also check the user's rights on the block itself, not only on the screen.
- Blocks are not secret: any active block can be referenced from page content (documented).
