"""Synced Elements on WordPress, end to end over HTTP: the library screen, convert, render, detach, caches, rights.

    python3 tests/e2e/wordpress.py wordpress

Needs the lab with the plugin installed (run.sh does it). Removes what it creates; titles start with "E2E".
"""

import json
import re
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import site_under_test as site  # noqa: E402
from site_under_test import SCREEN, Session, address, check, content, database, instance, layout, new_block, new_page, save, text, visitor, wp  # noqa: E402

RUN = str(int(time.time()))
admin, guest = Session("admin"), visitor()
admin.open_customizer()
EDITOR = "e2e_editor"


def posts(kind="syncel_block"):
    return {title: (int(post), status) for post, title, status in database(f"SELECT ID, post_title, post_status FROM #__posts WHERE post_type = '{kind}'")}


def count():
    return int(database("SELECT COUNT(*) FROM #__posts WHERE post_type = 'syncel_block'")[0][0])


def press(session, action, screen=SCREEN, **fields):
    """A button of the library screen: its form, with the nonce the screen printed."""
    _, html = session.request(screen)
    form = next((f for f in re.findall(r"<form.*?</form>", html, re.S) if f'value="{action}"' in f and all(f'value="{v}"' in f for v in fields.values() if isinstance(v, int))), "")
    nonce = re.search(r'name="_wpnonce" value="(\w+)"', form)
    return session.request(SCREEN, {"syncel_action": action, "_wpnonce": nonce.group(1) if nonce else "none", **{f"syncel_{k}": str(v) for k, v in fields.items()}})


def seen(page):
    status, html = guest.request(address(page))
    return html if status == 200 else f"HTTP {status}"


def headline(name, field, before):
    return {"type": "headline", "props": {"content": "x"}, "source": {"query": {"name": name}, "props": {"content": {"name": field, "filters": {"before": before}}}}}


def row_of(block):
    return next((r for r in admin.request(SCREEN)[1].split("<tr>") if f"#{block}<" in r), "")


pages, blocks = [], []
site.wp("user", "create", EDITOR, "e2e-editor@example.test", "--role=editor", "--user_pass=yootheme-local-123")
site.wp("eval", f"$s = json_decode((string) get_option('yootheme', '{{}}'), true); $s['library']['e2e'] = ['type' => 'text', 'name' => 'E2E preset', 'props' => ['content' => 'preset{RUN}']]; update_option('yootheme', wp_json_encode($s));")
try:
    # --- library screen
    status, html = admin.request(SCREEN)
    check("library screen", status == 200 and "New synced element" in html, (status, html[-300:]))
    before = count()
    admin.request(SCREEN, {"syncel_action": "new", "syncel_title": "E2E no nonce"})
    check("create without a nonce refused", count() == before)
    press(admin, "new", title=f"E2E <b>new</b> {RUN}")
    created = [t for t in posts() if t.endswith(f"new {RUN}")]
    check("create", len(created) == 1 and posts()[created[0]][1] == "private", posts())
    press(admin, "import", entry="e2e")
    imported = posts().get("E2E preset", (0, ""))
    check("import a preset", imported[1] == "private" and f"preset{RUN}" in content(imported[0]), imported)
    blocks += [posts()[t][0] for t in created] + [imported[0]]

    # --- convert route
    answer = json.loads(admin.route("syncel/convert", {"node": text(f"shared{RUN}"), "title": f"  E2E   shared {RUN} "}, "POST")[1])
    shared = answer["id"]
    blocks.append(shared)
    check("convert: the title without 'Private:'", answer["title"] == f"E2E shared {RUN}", answer)
    editor = Session(EDITOR)
    before, token = count(), admin.csrf
    for name, session, node, expected in [
        ("by a visitor", guest, text("x"), (400, 401, 403)), ("by an editor", editor, text("x"), (400, 401, 403)), ("of the page itself", admin, layout(), (400,)),
        ("of an instance", admin, instance(1), (400,)), ("of text", admin, "headline", (400,)), ("of a bad type", admin, {"type": "<img src=x>"}, (400,)),
        ("too large", admin, text("x" * 1000100), (400,)),
    ]:
        session.csrf = token
        status, body = session.route("syncel/convert", {"node": node}, "POST")
        check(f"convert refused: {name}", status in expected, (status, body))
    admin.csrf = "0" * 10
    check("convert refused: wrong token", admin.route("syncel/convert", {"node": text("x")}, "POST")[0] in (400, 401, 403))
    admin.csrf = token
    check("nothing stored by refused calls", count() == before)

    # --- render
    dynamic = new_block(admin, f"E2E dynamic {RUN}", headline("pages.singlePage", "title", "HOST="))
    outer = new_block(admin, f"E2E outer {RUN}", {"type": "section", "children": [{"type": "row", "children": [{"type": "column", "children": [text(f"outer{RUN}"), instance(shared)]}]}]})
    own = new_block(admin, f"E2E self {RUN}", text("x"))
    save(admin, own, layout(text(f"self{RUN}"), instance(own)))
    draft = new_block(admin, f"E2E draft {RUN}", text(f"draft{RUN}"))
    wp("post", "update", str(draft), "--post_status=draft")
    secret = new_page(f"E2E secret {RUN}", text(f"secret{RUN}"))
    wp("post", "update", str(secret), "--post_status=private")
    blocks += [dynamic, outer, own, draft]
    alpha = new_page(f"E2E alpha {RUN}", *map(instance, (shared, dynamic)))
    bravo = new_page(f"E2E bravo {RUN}", instance(dynamic), instance(99999999))
    refused = new_page(f"E2E refused {RUN}", text(f"host{RUN}"), instance(secret), instance(draft))
    cycle = new_page(f"E2E cycle {RUN}", instance(own))
    nested = new_page(f"E2E nested {RUN}", instance(outer))
    pages += [secret, alpha, bravo, refused, cycle, nested]
    html = seen(alpha)
    check("visitor sees the synced element", f"shared{RUN}" in html and f'data-syncel-block="{shared}"' in html, html[-300:])
    check("visitor sees no builder link", "Edit original" not in html)
    check("dynamic content uses the page it is on", f"HOST=E2E alpha {RUN}" in html and f"HOST=E2E bravo {RUN}" in seen(bravo))
    check("a missing one leaves a comment", "<!-- syncel: missing -->" in seen(bravo))
    html = seen(refused)
    check("a private page and a draft are refused", f"host{RUN}" in html and f"secret{RUN}" not in html and f"draft{RUN}" not in html, html[-300:])
    html = seen(cycle)
    check("one inside itself stops", html.count(f"self{RUN}") == 1 and "<!-- syncel: cycle -->" in html)
    check("one inside another", f"outer{RUN}" in seen(nested) and f"shared{RUN}" in seen(nested))
    check("no page of its own", guest.request(f"/?syncel_block=e2e-shared-{RUN}")[0] == 404 and guest.request(f"/?p={shared}&post_type=syncel_block")[0] == 404)

    # --- used in
    press(admin, "reindex")
    check("used in: the page and the outer one", f"E2E alpha {RUN}" in row_of(shared) and f"E2E outer {RUN}" in row_of(shared), row_of(shared))
    save(admin, bravo, layout(instance(shared)))
    check("used in: follows a save", f"E2E bravo {RUN}" in row_of(shared) and f"E2E bravo {RUN}" not in row_of(dynamic), row_of(shared))
    check("titles are escaped", "<b>new</b>" not in admin.request(SCREEN)[1])

    # --- detach
    save(admin, bravo, layout(instance(dynamic, detach=True), instance(shared)))
    check("detach keeps a copy and the other instance", '"fragment"' in content(bravo) and "HOST=" in content(bravo) and content(bravo).count('"syncel_block"') == 1 and '"detach"' not in content(bravo), content(bravo)[-600:])
    save(admin, dynamic, layout(text(f"changed{RUN}")))
    check("the copy no longer follows", f"HOST=E2E bravo {RUN}" in seen(bravo) and f"changed{RUN}" in seen(alpha), "")

    # --- one event per change, with every page that shows it
    wp("eval", f"add_action('syncel/block_changed', fn($b, $p) => print(\"\\nEVENT $b \" . implode(',', $p)), 10, 2); $p = get_post({shared}); wp_update_post(wp_slash((array) $p)); wp_trash_post({shared}); wp_untrash_post({shared});")
    out = wp("eval", f"add_action('syncel/block_changed', fn($b, $p) => print(\"\\nEVENT $b \" . implode(',', $p)), 10, 2); wp_trash_post({shared}); wp_untrash_post({shared});")
    event = re.findall(r"EVENT (\d+) (\S*)", out)
    check("one event for all changes of a request", len(event) == 1 and int(event[0][0]) == shared and {outer, alpha, bravo, nested} <= {int(i) for i in event[0][1].split(",")}, out)
    check("back from the trash it shows again", posts()[f"E2E shared {RUN}"][1] == "private" and f"shared{RUN}" in seen(alpha))

    # --- duplicate, trash
    press(admin, "duplicate", block=shared)
    copy = posts().get(f"E2E shared {RUN} (copy)", (0, ""))
    blocks.append(copy[0])
    check("duplicate", copy[1] == "private" and content(copy[0]) == content(shared), copy)
    _, html = admin.request(f"{SCREEN}&syncel_trash={shared}")
    check("trash asks first and shows the places", "to the trash?" in html and f"E2E alpha {RUN}" in html and posts()[f"E2E shared {RUN}"][1] == "private")
    press(admin, "trash", screen=f"{SCREEN}&syncel_trash={shared}", block=shared)
    check("trash", posts()[f"E2E shared {RUN}"][1] == "trash" and f"shared{RUN}" not in seen(alpha))
    page = alpha
    admin.request(SCREEN, {"syncel_action": "trash", "syncel_block": str(page), "_wpnonce": "none"})
    check("a page cannot be trashed here", database(f"SELECT post_status FROM #__posts WHERE ID = {page}")[0][0] == "publish")

    # --- rights
    status, html = editor.request(SCREEN)
    check("an editor cannot open the screen", "New synced element" not in html, status)
    status, html = guest.request(SCREEN)
    check("a visitor cannot open the screen", "New synced element" not in html, status)
    check("not in REST or search", guest.request("/?rest_route=/wp/v2/syncel_block")[0] == 404 and f"E2E dynamic {RUN}" not in guest.request(f"/?s=changed{RUN}")[1])
finally:
    wp("post", "delete", *[str(post) for post in {*pages, *blocks} if post], "--force")
    wp("user", "delete", EDITOR, "--yes", "--reassign=1")
    wp("eval", "$s = json_decode((string) get_option('yootheme', '{}'), true); unset($s['library']['e2e']); update_option('yootheme', wp_json_encode($s));")
print(f"{site.passed} passed, {site.failed} failed")
sys.exit(1 if site.failed else 0)
