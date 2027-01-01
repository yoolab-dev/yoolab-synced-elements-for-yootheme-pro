=== Yoolab Synced Elements for YOOtheme Pro ===
Contributors: adioskid
Tags: yootheme, page builder, reusable blocks, synced, global
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: {{VERSION}}
License: MIT
License URI: https://opensource.org/license/mit

Builder content stored once and placed on many pages: edit it in one place, and dynamic content still resolves against each page.

== Description ==

YOOtheme Pro's library saves a copy: once a section is placed on twenty pages, changing it means editing twenty pages. Synced Elements stores the content once and places a reference to it instead.

* **Synced Element** builder element (in the "Yoolab" group of the element picker): pick a block by name, and the page shows the block's current content.
* **Dynamic content follows the host page.** A block that shows "page title" or a posts loop resolves it against the page it is placed on, not against the block.
* **Edit original:** in the customizer preview, a link opens the block in its own builder; closing it returns to the page you came from. Only users who may edit the block see the link.
* **Appearance → Synced Elements:** every block with where it is used (pages, builder templates, library entries, other blocks). Create a block, import one from the YOOtheme library, duplicate it, or move it to the trash after a screen that lists its uses.
* **Convert in the builder:** the "Save in Library" icon of a section or element also offers "Convert to synced element": it stores that content as a block and leaves a reference in its place.
* **Detach:** tick "Detach on save" on one instance to turn it into an ordinary copy that no longer follows the block.
* **Caches:** saving, trashing or restoring a block cleans the cache of every page that uses it, including LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache when active.

Safety nets:

* A block placed inside itself, nesting deeper than 5 levels, or a deleted or unpublished block renders nothing for visitors and shows a notice in the customizer.
* Blocks do not show up in search or REST.
* A page renders at most 200 synced elements, and missing ones write at most 20 log lines per request.
* The plugin refuses to run below YOOtheme Pro 5.0.60, because older versions let anyone run code on the server (CVE-2026-154967). On an older version, synced elements stay hidden until you update YOOtheme Pro; nothing is deleted.

Requires YOOtheme Pro 5.0.60 or newer (sold separately by YOOtheme GmbH).

Yoolab Synced Elements for YOOtheme Pro is not affiliated with or endorsed by YOOtheme GmbH. "YOOtheme" is a trademark of its owners.

Source code and issues: https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro

== Installation ==

1. Install and activate the plugin.
2. Go to Appearance → Synced Elements, type a name under **New synced element** and click **Create and open in builder**, or import a section you already saved in the YOOtheme library. You can also convert content that is already on a page: click its "Save in Library" icon in the builder. The block opens in the YOOtheme builder; build it and save.
3. Edit any page with the YOOtheme builder, add the **Synced Element** element from the Yoolab group and pick the block.

== Frequently Asked Questions ==

= What happens to my pages if I deactivate or delete the plugin? =

Placed blocks stop rendering (YOOtheme shows nothing for an element type it does not know). Deleting the plugin removes its index of where blocks are used and keeps the blocks themselves, so reinstalling brings everything back.

= Can I change one page without changing the others? =

Yes: tick "Detach on save" on that instance and save. The page keeps a copy of the block that you can edit freely after reloading the builder.

= Does it work with page caches? =

Yes. When a block changes, the plugin clears the cache of every page using it for the cache plugins listed above, and fires the `syncel/block_changed` action (block id, list of post ids) for any other cache.

= Are blocks secret? =

No. "Private" keeps a block off its own URL and out of search, but any active block can be shown on any page, and a user who can write page content could reference one. Do not put content in a block that some of your editors must not see.

= Is there a Joomla version? =

Yes, from version 0.3.0, for Joomla 5.4 and 6. It is a separate package on GitHub.

== Changelog ==

The full changelog is in CHANGELOG.md on GitHub: https://github.com/yoolab-dev/yoolab-synced-elements-for-yootheme-pro/blob/main/CHANGELOG.md

= 0.4.2 =
* Large sites: with one synced element on thousands of pages, the library screen opens again and the page caches are emptied after a change.
* "Reindex" no longer stops halfway on a large site.
* "Used in" names 20 pages for each element and says how many more there are.

= 0.4.1 =
* Needs WordPress 7.2 or newer.
* The dialog behind "Save in Library" in the builder has a name for screen readers.

= 0.4.0 =
* Needs PHP 8.4 and WordPress 6.7 or newer.
* A fault in the plugin never takes a page or a save down.
* The message after converting no longer says "Private: …".

= 0.3.0 =
* Joomla support, as a separate package on GitHub.
* Clearer notice in the builder preview when a synced element is unavailable.

= 0.2.0 =
* New: convert a section or an element into a synced element inside the builder.
* Converted sections and imported presets render without an extra section around them.
* Needs YOOtheme Pro 5.0.60 or newer. On older versions the plugin turns itself off and synced elements stay hidden.
* New name and folder. Coming from 0.1.0: deactivate and delete the old plugin, install this one, then open Appearance → Synced Elements once. Blocks and pages are kept.

= 0.1.0 =
* First release (WordPress): Synced Element builder element, Edit original, Appearance → Synced Elements screen with "Used in", import from the YOOtheme library, detach, cache purge, guards against loops and missing blocks.
