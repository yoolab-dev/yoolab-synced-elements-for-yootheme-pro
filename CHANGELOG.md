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
- Refuses to run below YOOtheme Pro 5.0.53 (CVE-2026-102785), with an admin notice.
