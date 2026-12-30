#!/usr/bin/env python3
"""Does the installed plugin do its work? For upgrade.sh, which installs it and compares versions.

Usage: python3 tests/e2e/works.py <wordpress|joomla|joomla54> <prepare|on|off|kept>
  prepare: a synced element and two pages with it, once · on: both pages show it, and what the builder saves in it
  off: the pages go on without it · kept: prints what an update must not change (the synced elements, the pages, the settings)
"""

import json
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from site_under_test import JOOMLA, Session, address, database, instance, layout, new_block, new_page, save, text, visitor, wp  # noqa: E402

BLOCK, PAGES = "E2E upgrade block", ("E2E upgrade one", "E2E upgrade two")
table, key = ("#__content", "id, title") if JOOMLA else ("#__posts", "ID, post_title")
title = key.split(", ")[1]
state = "state >= 0" if JOOMLA else "post_status IN ('publish', 'private')"


def ids(name):
    return [int(row[0]) for row in database(f"SELECT {key} FROM {table} WHERE {title} = '{name}' AND {state} ORDER BY 1")]


mode = sys.argv[2]
if mode == "prepare":
    if not ids(BLOCK):
        admin = Session("admin")
        admin.open_customizer()
        block = new_block(admin, BLOCK, text("BLOCK-v1"))
        for page in PAGES:
            new_page(page, text(f"HOST {page}"), instance(block))
    sys.exit(0)

if mode == "kept":
    body = "`fulltext`" if JOOMLA else "post_content"
    rows = database(f"SELECT {key}, {'state' if JOOMLA else 'post_status'}, HEX({body}) FROM {table} WHERE {title} LIKE 'E2E upgrade%' AND {state} ORDER BY 1")
    # Joomla: the category of the synced elements, which the plugin knows by its id.
    params = database("SELECT params FROM #__extensions WHERE element = 'syncel' AND folder = 'system'")[0][0] if JOOMLA else ""
    print(json.dumps([rows, params]))
    sys.exit(0)

guest = visitor()
pages = {page: guest.request(address(ids(page)[0])) for page in PAGES if ids(page)}
hosts = all(status == 200 and f"HOST {page}" in html for page, (status, html) in pages.items())
if mode == "off":
    sys.exit(0 if hosts and not any("BLOCK-v" in html for _, html in pages.values()) else f"{[(p, s) for p, (s, _) in pages.items()]}")

block, value = ids(BLOCK)[0], f"BLOCK-v1 {time.time()}"
shown = len(pages) == 2 and all("BLOCK-v1" in html for _, html in pages.values())
admin = Session("admin")
admin.open_customizer()
status, answer = save(admin, block, layout(text(value)))
followed = all(value in guest.request(address(ids(page)[0]))[1] for page in PAGES)
save(admin, block, layout(text("BLOCK-v1")))
sys.exit(0 if hosts and shown and status == 200 and followed else f"hosts {hosts}, shown {shown}, save {status} {answer[:200]}, pages follow {followed}")
