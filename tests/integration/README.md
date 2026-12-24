# Render checks on a real YOOtheme Pro (local only)

These checks need YOOtheme Pro, which is commercial, so they never run in CI. They use the shared
WordPress sandbox of the workspace (`page-builder/sandbox`, URL `http://localhost:8080`).

## Run

```sh
bin/build.sh wordpress 0.0.0-dev
# copy dist/wordpress/yoolab-synced-elements-for-yootheme-pro plus tests/integration into wp-content/plugins/yoolab-synced-elements-for-yootheme-pro, then:
wp plugin activate yoolab-synced-elements-for-yootheme-pro
wp eval-file wp-content/plugins/yoolab-synced-elements-for-yootheme-pro/tests/integration/fixtures.php   # prints ids as JSON
```

Fetch each page as a visitor (`curl -sL "http://localhost:8080/?page_id=<id>"`) and compare:

| Page | Expected |
|---|---|
| `syncel-it-alpha` | `SYNCEL-STATIC`, headline = "Syncel Alpha" (host page title), site title, `data-syncel-block="<ctaId>"` |
| `syncel-it-bravo` | the same block with headline "Syncel Bravo"; `<!-- syncel: missing -->` for id 999999 |
| `syncel-it-refused` | `SYNCEL-HOST` only; **no** `SYNCEL-SECRET-PAGE` (private page) and **no** `SYNCEL-DRAFT-BLOCK`; two `missing` comments |
| `syncel-it-cycle` | `SYNCEL-SELF-OUTER` once and `<!-- syncel: cycle -->` |
| `syncel-it-loop` | three headlines equal to `loopTitles` (the `#parent` source inside a repeating Sublayout) |
| `?syncel_block=syncel-it-cta` | 404 (blocks are private) |

Edit once: change `SYNCEL-STATIC` in the block's content; both alpha and bravo show the change.
Each failure writes one `event=syncel.block_unavailable` WARN line per request to the PHP log.

Clean up afterwards: delete the `syncel-it-*` posts (`wp post delete <ids> --force`), deactivate
and remove the plugin.

## Builder UI (browser, logged in as an administrator)

Open the customizer on `syncel-it-alpha` with `section=builder` and check:

| Step | Expected |
|---|---|
| Builder tree | one "Synced Element" card, none of the block's elements |
| Preview | the block, with an **Edit original** button above it |
| Element settings → Content | select "Synced element" lists the private/published blocks as `Title (#id)` (no drafts), current one selected |
| Pick another block | live preview follows (e.g. "IT Self" shows the cycle notice) |
| Save Layout | `post_content` holds only `{"type":"syncel_block","props":{"block":<id>}}` |
| Click **Edit original** | the whole window opens the block's customizer with the block's builder; closing it returns to the page's builder (YOOtheme's `return` parameter) |
| Change the block in its builder, Save Layout | WordPress stores `{rendered HTML}\n<!--more-->\n<!-- {json} -->`; the host pages show the change |
| `syncel-it-bravo` preview | notice "Synced element #999999 is not available…" |
| Visitor view | no Edit original button, no notice |

## Library screen (Appearance → Synced Elements)

Seed one entry of YOOtheme's library and one builder template that places the CTA block, e.g.
with `wp eval` through `YOOtheme\app(YOOtheme\Storage::class)->set('library.syncelit', …)` and
`->set('templates.syncelit', …)`; delete both keys afterwards.

| Step | Expected |
|---|---|
| First visit | backfill runs once (`syncel_indexed` = 1) |
| List | every block with status ("Active" / "Not shown (draft)") and **Used in**: pages, templates (`Template: …`), library entries (`Library: …`) and blocks placed in other blocks |
| Import and open in builder | a new private block holding the library entry (wrapped in a layout) opens in its builder; Close returns to the screen |
| Create and open in builder | a new block opens on YOOtheme's "New Layout" screen, like any new page |
| Duplicate | "Title (copy)" appears |
| Move to trash… | a confirmation lists every place using it; confirming trashes it; host pages render `<!-- syncel: missing -->` |
| Rebuild "Used in" index | notice "The "Used in" index was rebuilt." |
| POST with a bad nonce | 403; logged out: redirect to the login |

## Detach and cache purge (M3)

| Step | Expected |
|---|---|
| Alpha builder → element → tick **Detach on save** → Save Layout | `post_content` holds a `fragment` with the block's rows, no `syncel_block`; visitor output keeps the content without `data-syncel-block`; Alpha leaves the "Used in" index |
| Reopen the builder | a "Sublayout" card instead of "Synced Element" |
| Change the block | Bravo shows the change, Alpha does not |
| A block placed in a block placed on a page (`wp eval`: block "outer" holding the CTA, page "nested" holding outer) | the page renders the CTA through both levels |
| Listen to `syncel/block_changed`, then update, trash and restore the CTA in one request | **one** event: `block=<cta> posts=<outer>,<bravo>,<alpha>,<nested>` |
| Restore the CTA from the trash | status back to `private` (WordPress would make it a draft, which renders nothing) |

## Last run

2026-12-13, YOOtheme Pro 5.0.56, WordPress sandbox, PHP 8.4.28:
- render rows: all passed; the edit propagated to both pages; four WARN lines for the four
  failing instances;
- builder UI rows: all passed. Only console error: YOOtheme's own `customizer.js` "unload is not
  allowed" policy message. Edit original found that WordPress stores the layout **after** the
  rendered HTML and `<!--more-->`; the reader was fixed to match YOOtheme's own pattern.
- library screen rows (M2): all passed. Found and fixed: `get_posts(['post_type' => 'any'])`
  skips types excluded from search, so a block placed inside another block was missing from
  "Used in".
- detach and purge rows (M3): all passed. Found and fixed: trash/restore fire save_post too
  (5 events for 3 changes, now one per block at shutdown), and WordPress 5.6+ restores trashed
  posts as drafts (now the previous status for blocks).

## Convert to synced element (builder)

On a page with a section of elements, click **Save in Library** on an element, then on a section.

| Step | Expected |
|---|---|
| Dialog | title "Save", a name field, Cancel / Save in Library / Convert to synced element on one line |
| Save in Library | YOOtheme's own "Save Element Preset" dialog, unchanged |
| Convert (element) | the element is replaced by a "Synced Element" card; a private block holds it; success notification |
| Convert (section) | the section is replaced by a section holding one "Synced Element" card |
| Save Layout, visitor view | same look as before; no section inside another; no Edit original |
| Preview → Edit original | the block's builder; Close returns to the page's builder |

Route (`POST admin-ajax.php?action=yootheme&yootheme=syncel/convert`, JSON `{node, title}`): admin with
the `X-XSRF-Token` nonce → 200 `{id, title}`; no or bad token → 401; editor → 403; `layout`, a
`syncel_block`, a non-identifier type or a node over 1 MB → 400. Rows and columns have no
"Save in Library" icon in YOOtheme 5.0.60, so they cannot be converted.
