# Render checks on a real YOOtheme Pro (local only)

These checks need YOOtheme Pro, which is commercial, so they never run in CI. They use the shared
WordPress sandbox of the workspace (`page-builder/sandbox`, URL `http://localhost:8080`).

## Run

```sh
bin/build.sh wordpress 0.0.0-dev
# copy dist/wordpress/syncel plus tests/integration into wp-content/plugins/syncel, then:
wp plugin activate syncel
wp eval-file wp-content/plugins/syncel/tests/integration/fixtures.php   # prints ids as JSON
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

## Last run

2026-12-13, YOOtheme Pro 5.0.56, WordPress sandbox, PHP 8.4.28:
- render rows: all passed; the edit propagated to both pages; four WARN lines for the four
  failing instances;
- builder UI rows: all passed. Only console error: YOOtheme's own `customizer.js` "unload is not
  allowed" policy message. Edit original found that WordPress stores the layout **after** the
  rendered HTML and `<!--more-->`; the reader was fixed to match YOOtheme's own pattern.
