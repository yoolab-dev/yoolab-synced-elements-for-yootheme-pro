# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting ("Security" tab → "Report a
  vulnerability") once the repository is published.
- Include the affected version, the CMS (WordPress / Joomla) and YOOtheme Pro version, and steps
  to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **What an instance can render:** only a block record of the plugin's own type
  (`syncel_block` on WordPress) in status `private` or `publish`. Any other post id, a draft or a
  trashed block renders nothing. A report showing an instance that renders other content is in
  scope.
- **Who can do what:** placing an instance needs the right to edit the page in the YOOtheme
  builder, as for any element. Blocks are edited in the builder with the post's own edit
  capability (`capability_type` page).
- **Nesting:** a block placed inside itself, or more than 5 levels deep, renders nothing (no
  infinite recursion).
- **Requests and cookies:** the plugin sets no cookies and calls no third party. It adds one route,
  `syncel/convert` (POST), which stores a builder node as a new private block. It needs YOOtheme's
  CSRF token and the `edit_theme_options` capability, and refuses nodes over 1 MB.
- **Logs:** a missing or cyclic block writes one structured WARN line per request
  (`event=syncel.block_unavailable block=<id> reason=<reason>`); no content, no user data.
- **YOOtheme Pro floor:** the plugin refuses to run below 5.0.60 (excludes CVE-2026-154967 and CVE-2026-102785).
