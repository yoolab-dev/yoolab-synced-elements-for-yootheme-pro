# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting ("Security" tab → "Report a
  vulnerability").
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla) and YOOtheme Pro version, and steps
  to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **What an instance can render:** only a block record of the plugin's own type
  (`syncel_block` on WordPress) in status `private` or `publish`. Any other post id, a draft or a
  trashed block renders nothing. On Joomla: only an article of the plugin's own category, unpublished
  or published; any other article, a trashed or an archived one renders nothing. A report showing an instance that renders other content is in
  scope.
- **Who can do what:** placing an instance needs the right to edit the page in the YOOtheme
  builder, as for any element. Blocks are edited in the builder with the post's own edit
  capability (`capability_type` page). On Joomla: `core.edit` on templates (what YOOtheme's
  customizer asks for) plus `core.edit` or `core.edit.own` on the article; creating one also needs
  `core.create` on articles.
- **Nesting:** a block placed inside itself, or more than 5 levels deep, renders nothing (no
  infinite recursion).
- **Requests and cookies:** the plugin sets no cookies. Its only external request asks GitHub for new
  versions of the plugin: WordPress twice a day at most, Joomla through its own updater. The downloaded file must match the
  checksum of the release. It adds one route,
  `syncel/convert` (POST), which stores a builder node as a new block. It needs YOOtheme's
  CSRF token and the `edit_theme_options` capability (on Joomla the rights above), and refuses nodes
  over 1 MB. On Joomla the library screen is served by `com_ajax`, which checks nothing itself: the
  plugin checks the client, the user's rights and, for every write, the form token.
- **Logs:** a missing or cyclic block writes one structured WARN line per request
  (`event=syncel.block_unavailable block=<id> reason=<reason>`); no content, no user data.
- **Faults:** when the plugin breaks, an instance renders nothing. It never shows content that the checks above refuse. The
  PHP error log names the fault.
- **YOOtheme Pro floor:** the plugin refuses to run below 5.0.60 (excludes CVE-2026-154967 and CVE-2026-102785).
