"""One synced element on thousands of pages: the library screen, a save and the index stay within PHP's usual memory.

    python3 tests/e2e/large_site.py <a site of the lab>        PAGES=5000: another number

Needs the lab with the plugin installed (run.sh does it). PHP keeps the limits of the CMSs' own images: 128 MB, which WordPress raises to
256 MB on its admin screens. Each page is 30 KB, so loading them all at once cannot pass. Removes what it creates.
"""

import os
import re
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import site_under_test as site  # noqa: E402
from site_under_test import JOOMLA, SCREEN, TARGET, Session, check, database, instance, layout, log_mark, new_block, php_log, save, shell, stored, text  # noqa: E402

PAGES = int(os.environ.get("PAGES", "5000"))
SHOWN, SHOWN_BEFORE_TRASH = 20, 100  # UsageIndex
TITLE = f"E2E large {int(time.time())}"
TABLE = "#__content" if JOOMLA else "#__posts"
TITLES = "title" if JOOMLA else "post_title"
# In place of a page cache: WP Rocket's function, which reads the page it is asked to purge. And what the plugin announces.
STAND_IN = """<?php
function rocket_clean_post($id) { get_post($id); get_post_meta($id); $GLOBALS['e2e_purged'] = ($GLOBALS['e2e_purged'] ?? 0) + 1; }
add_action('syncel/block_changed', static fn($block, $pages) => update_option('e2e_large', $block . ' ' . count($pages) . ' ' . ($GLOBALS['e2e_purged'] ?? 0), false), 10, 2);
"""
MU_PLUGIN = "wp-content/mu-plugins/e2e-large.php"


def seed(block):
    """Straight into the database: through the CMS it would take minutes."""
    start, end = stored(layout(instance(block), text("FILL"))).split("FILL")
    content = f"CONCAT({site.quote(start)}, REPEAT(MD5(seq), 930), {site.quote(end)})"
    if JOOMLA:
        database("INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up, images, urls, attribs, metadata, metakey,"
                 f" metadesc, access, language) SELECT CONCAT('{TITLE} ', seq), CONCAT('e2e-large-', seq), '', {content}, 1, 2, NOW(), 0, NOW(), NOW(), '{{}}', '{{}}', '{{}}', '{{}}',"
                 f" '', '', 1, '*' FROM seq_1_to_{PAGES}")
    else:
        database("INSERT INTO #__posts (post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, post_name, to_ping, pinged, post_modified,"
                 f" post_modified_gmt, post_content_filtered, post_type) SELECT 1, NOW(), NOW(), {content}, CONCAT('{TITLE} ', seq), '', 'publish', CONCAT('e2e-large-', seq), '', '',"
                 f" NOW(), NOW(), '', 'page' FROM seq_1_to_{PAGES}")


def timed(name, call):
    start = time.monotonic()
    result = call()
    print(f"note {TARGET} {name}: {time.monotonic() - start:.1f} s", flush=True)
    return result


def named(html):
    return len(re.findall(rf">(?:Module: )?{TITLE} \d", html))


def more(shown):
    return f"… and {PAGES - shown:,} more"


admin = Session("admin")
admin.open_customizer()
block = new_block(admin, f"{TITLE} element", text("before"))
if not JOOMLA:  # the button's form, while the screen has little to show
    form = next(f for f in re.findall(r"<form.*?</form>", admin.request(SCREEN)[1], re.S) if 'value="reindex"' in f)
    nonce = re.search(r'name="_wpnonce" value="(\w+)"', form).group(1)
start = log_mark()
try:
    seed(block)
    if not JOOMLA:
        shell('mkdir -p wp-content/mu-plugins && printf %s "$2" >"$1"', MU_PLUGIN, STAND_IN)
        status, html = timed("reindex", lambda: admin.request(SCREEN, {"syncel_action": "reindex", "_wpnonce": nonce}))
        indexed = int(database(f"SELECT COUNT(*) FROM #__postmeta WHERE meta_key = '_syncel_uses' AND meta_value = '{block}'")[0][0])
        check("reindex finds every page", status == 200 and indexed == PAGES, (status, indexed, html[-300:]))

    status, html = timed("library screen", lambda: admin.request(SCREEN))
    row = next((r for r in html.split("<tr>") if f"#{block}<" in r), "")
    check("library screen: the first pages and how many are left", status == 200 and named(row) == SHOWN and more(SHOWN) in row, (status, named(row), row[-200:] or html[-300:]))
    status, html = timed("question before the trash", lambda: admin.request(f"{SCREEN}&syncel_trash={block}"))
    check("question before the trash: more of them", status == 200 and named(html) == SHOWN_BEFORE_TRASH and more(SHOWN_BEFORE_TRASH) in html, (status, named(html), html[-300:]))

    status, body = timed("save", lambda: save(admin, block, layout(text("after"))))
    check("the element is saved", status == 200, (status, body[:300]))
    if not JOOMLA:
        for _ in range(120):  # the builder has its answer before WordPress purges
            said = database("SELECT option_value FROM #__options WHERE option_name = 'e2e_large'")
            if said and said[0][0].startswith(f"{block} "):
                break
            time.sleep(0.5)
        check("every page is purged and announced", said == [[f"{block} {PAGES} {PAGES}"]], said)
    log = php_log(start)
    check("PHP never ran out of memory", "Allowed memory size" not in log, next((line for line in log.splitlines() if "Allowed memory size" in line), ""))
finally:
    if not JOOMLA:
        shell(f"rm -f {MU_PLUGIN}")
        database(f"DELETE FROM #__options WHERE option_name = 'e2e_large'; DELETE m FROM #__postmeta m JOIN #__posts p ON p.ID = m.post_id WHERE p.post_title LIKE '{TITLE} %'")
    database(f"DELETE FROM {TABLE} WHERE {TITLES} LIKE '{TITLE} %'")
print(f"{TARGET} {PAGES} pages: {site.passed} passed, {site.failed} failed")
sys.exit(1 if site.failed else 0)
