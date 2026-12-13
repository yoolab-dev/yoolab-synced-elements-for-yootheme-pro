# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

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
- Refuses to run below YOOtheme Pro 5.0.53 (CVE-2026-102785), with an admin notice.
