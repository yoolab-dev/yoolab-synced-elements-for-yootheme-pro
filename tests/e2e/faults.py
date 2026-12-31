#!/usr/bin/env python3
"""What happens when the plugin breaks. Each file of the installed copy is taken away or cut short, as an update that stopped
halfway does, and some of its functions throw. Every time: visitors get the page, at worst without the synced element; pages
can be saved and keep the reference to it, so nothing is lost. All of it is undone again, also when the script stops.

Usage: python3 tests/e2e/faults.py <wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all>   (all: at the same time)
  Installs dist/'s zip of VERSION (default 0.0.0-dev) first.
"""

import re
import signal
import subprocess
import sys
import time
from pathlib import Path

if sys.argv[1:2] == ["all"]:
    sites = [subprocess.Popen([sys.executable, __file__, target, *sys.argv[2:]]) for target in ("wordpress", "joomla", "joomla54", "wordpress-php86", "joomla-php85")]
    signal.signal(signal.SIGTERM, lambda *_: [one.terminate() for one in sites])
    sys.exit(max(abs(one.wait()) for one in sites))

sys.path.insert(0, str(Path(__file__).parent))
import site_under_test as site  # noqa: E402
from site_under_test import (  # noqa: E402
    ENTRY, JOOMLA, PLUGIN, TARGET, Session, address, check, content, cut_short, hide, inject, instance, layout, log_mark, new_block, new_page, php_log,
    repair, save, shell, text)


def look(name, locked=False, shown=True, detached=True, logged=True, screen=True):
    """locked: the plugin could not start; shown: visitors see the synced element; detached: "Detach on save" still works;
    screen: the library screen works. It may say that it does not, rather than call a synced element unused."""
    print(f"{TARGET}: {site.passed} passed, {site.failed} failed; next: {name}", file=sys.stderr, flush=True)
    mark = log_mark()
    if locked:
        shown = detached = False

    status, html = admin.request("/administrator/index.php" if JOOMLA else "/wp-admin/index.php")
    check(f"{name}: the dashboard", status == 200 and "</html>" in html and (not locked or JOOMLA or "could not start" in html), (status, html[-200:]))
    status, html, data = admin.open_customizer()
    check(f"{name}: the customizer opens", status == 200 and data.get("config"), (status, html[-200:]))

    # A page and the synced element in it, saved in their builders.
    value = f"{name} {time.time()}"
    status, body = save(admin, PAGE, layout(text(f"HOST {value}"), instance(BLOCK)))
    kept = content(PAGE)
    check(f"{name}: a page is saved", status == 200 and f"HOST {value}" in kept, (status, body[-300:]))
    check(f"{name}: the page keeps the reference", f'"block":{BLOCK}' in kept and '"syncel_block"' in kept, kept[-300:])
    status, body = save(admin, BLOCK, layout(text(f"BLOCK {value}")))
    check(f"{name}: a synced element is saved", status == 200 and f"BLOCK {value}" in content(BLOCK), (status, body[-300:]))

    status, html = guest.request(address(PAGE))
    check(f"{name}: visitors get the page", status == 200 and "</html>" in html and f"HOST {value}" in html and "injected fault" not in html, (status, html[-200:]))
    check(f"{name}: synced element shown {shown}", (f"BLOCK {value}" in html) == shown)

    # Detach replaces the reference by a copy: after a fault one of the two must be there.
    status, body = save(admin, LOOSE, layout(text("HOST"), instance(BLOCK, detach=True)))
    kept = content(LOOSE)
    copied = '"fragment"' in kept and f"BLOCK {value}" in kept and "syncel_block" not in kept
    check(f"{name}: detach works {detached}", status == 200 and copied == detached and (copied or f'"block":{BLOCK}' in kept), (status, kept[-300:]))

    if screen and not locked and shown:
        status, html = admin.request(site.SCREEN)
        check(f"{name}: the library screen", status == 200 and f"#{BLOCK}<" in html, (status, html[-200:]))

    log = php_log(mark)
    if locked:
        check(f"{name}: the log says so", '"where":"boot"' in log, log[-300:])
    elif logged:
        check(f"{name}: the log names it", '"event":"failed"' in log, log[-300:])
    else:
        check(f"{name}: nothing failed", '"failed"' not in log, re.findall('.*"failed".*', log)[:2])
    fatal = [line for line in re.findall("PHP (?:Fatal|Parse|Warning|Deprecated).*", log) if "syncel" in line]
    check(f"{name}: no fatal error or warning", not fatal, fatal[:1])


site.install()
repair()
admin = Session("admin")
guest = site.visitor()
admin.open_customizer()
BLOCK = new_block(admin, "E2E faults block", text("BLOCK"))
PAGE, LOOSE = new_page("E2E faults page", text("HOST")), new_page("E2E faults detach", text("HOST"))

ADAPTER = "modules/syncel-joomla/src/" if JOOMLA else "modules/syncel-wordpress/src/"
STORE = ADAPTER + ("JoomlaBlockStore.php" if JOOMLA else "WpBlockStore.php")
CORE = "modules/syncel/src/"
GONE = {"shown": False, "detached": False}
FAULTS = (  # file, function, what changes
    (CORE + "Resolver.php", "inject", {"shown": False}),
    (CORE + "Resolver.php", "detach", {"detached": False}),
    (CORE + "Resolver.php", "rows", {"detached": False}),
    (CORE + "Resolver.php", "guard", GONE),
    (CORE + "Resolver.php", "json", GONE),
    (CORE + "Resolver.php", "content", {"shown": False}),
    (CORE + "LayoutJson.php", "fromContent", GONE),
    (CORE + "Picker.php", "options", {}),
    (STORE, "layout", GONE),
    (STORE, "find", GONE),
    (STORE, "all", {}),
    (ADAPTER + "CachePurger.php", "changed" if JOOMLA else "remember", {}),
    (ADAPTER + "Listener/ConvertListener.php", "add", {}),
    *((
        (ADAPTER + "AdminScreen.php", "menu", {}),
        (ADAPTER + "BlockCategory.php", "id", GONE),
        (ADAPTER + "Placements.php", "uses", {"screen": False}),
    ) if JOOMLA else (
        (ADAPTER + "AdminPage.php", "add", {"screen": False}),
        (ADAPTER + "BlockPostType.php", "add", {}),
        (ADAPTER + "UsageIndexer.php", "index", {}),
        (ADAPTER + "UsageIndexer.php", "posts", {"screen": False}),
    )),
)
try:
    site.look_at_files(every_request=True)
    look("healthy", logged=False)
    for file, function, changes in FAULTS:
        inject(file, function)
        look(f"fault in {Path(file).stem}::{function}", **changes)
        repair()
    # Updates.php is WordPress's update notice alone, autoload.php in the main folder is for the update from 0.3.0.
    files = [f for f in shell(f"cd {PLUGIN} && find modules -name '*.php' | sort").split() if not f.endswith("/Updates.php")]
    files += [ENTRY] if JOOMLA else []
    for file in [*files, "modules"]:
        hide(file)
        look(f"without {file}", locked=True)
        repair()
    for file in files:
        cut_short(file)
        look(f"with half of {file}", locked=True)
        repair()
    look("repaired", logged=False)
finally:
    repair()
    site.look_at_files(every_request=False)
    site.drop(PAGE, LOOSE, BLOCK)
print(f"{TARGET} faults: {site.passed} passed, {site.failed} failed")
sys.exit(1 if site.failed else 0)
