"""One lab site as the tests see it: the installed plugin, its database, faults in its files, an administrator."""

import base64
import json
import os
import re
import subprocess
import sys
import time
from datetime import datetime, timezone
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

HERE = Path(__file__).parent
TARGET = sys.argv[1]
JOOMLA = TARGET != "wordpress"
VERSION = os.environ.get("VERSION", "0.0.0-dev")
SLUG = "yoolab-synced-elements-for-yootheme-pro"
PLUGIN = "plugins/system/syncel" if JOOMLA else f"wp-content/plugins/{SLUG}"
ENTRY = "src/Extension/Syncel.php"
DATABASE = {"wordpress": "wordpress", "joomla": "joomla6", "joomla54": "joomla54"}[TARGET]
passed = failed = 0


def check(name, ok, detail=""):
    global passed, failed
    if ok:
        passed += 1
    else:
        failed += 1
        print(f"FAIL  {TARGET} {name}  -> {str(detail)[:400]}", flush=True)


def run(*args, input=None):
    done = subprocess.run([str(HERE / "lab/compose.sh"), *args], capture_output=True, text=True, input=input, stdin=None if input is not None else subprocess.DEVNULL)
    if done.returncode:
        raise RuntimeError(f"{args}: {done.stdout[-400:]} {done.stderr[-600:]}")
    return done.stdout


def shell(script, *args):
    return run("exec", "-T", TARGET, "sh", "-c", script, "sh", *args)


def wp(*args):
    return run("run", "--rm", "-T", "wp-cli", "wp", *args)


def database(statement):
    """Rows of one statement as lists of text; #__ is the site's prefix."""
    out = run("exec", "-T", "db", "mariadb", "-uroot", "-plab-local", DATABASE, "-N", "--raw", input=statement.replace("#__", PREFIX))
    return [line.split("\t") for line in out.splitlines()]


def quote(text):
    return "'" + text.replace("\\", "\\\\").replace("'", "''") + "'"


def text(content):
    return {"type": "text", "props": {"content": content}}


def instance(block, **props):
    return {"type": "syncel_block", "props": {"block": block, **props}}


def layout(*elements):
    column = {"type": "column", "children": list(elements)}
    return {"type": "layout", "children": [{"type": "section", "children": [{"type": "row", "children": [column]}]}]}


def stored(content):
    return "<!-- " + json.dumps(content, separators=(",", ":")) + " -->"


def new_page(title, *elements):
    """A published page (Joomla: article) with a builder layout; its id."""
    content = stored(layout(*elements))
    if not JOOMLA:
        return int(wp("post", "create", "--post_type=page", "--post_status=publish", f"--post_title={title}", f"--post_content={content}", "--porcelain"))
    alias = re.sub(r"[^a-z0-9]+", "-", title.lower()) + str(time.time_ns())
    database("INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up, images, urls, attribs, metadata,"
             f" metakey, metadesc, access, language) SELECT {quote(title)}, '{alias}', '', {quote(content)}, 1, 2, NOW(), MIN(id), NOW(), NOW(), '{{}}', '{{}}', '{{}}', '{{}}', '', '', 1, '*' FROM #__users")
    page = int(database(f"SELECT id FROM #__content WHERE alias = '{alias}'")[0][0])
    # Only an article with a workflow stage shows up on the site.
    database(f"INSERT INTO #__workflow_associations (item_id, stage_id, extension) VALUES ({page}, 1, 'com_content.article')")
    return page


def new_block(admin, title, node):
    """Through the plugin's own route, the one behind "Convert to synced element"."""
    status, body = admin.route("syncel/convert", {"node": node, "title": title}, "POST")
    if status != 200:
        raise RuntimeError(f"convert: {status} {body[:300]}")
    return json.loads(body)["id"]


def save(admin, page, content):
    """A page or a synced element saved the way the builder does it."""
    data = base64.b64encode(json.dumps({"id": page, "content": content, "collision": {"contentHash": ""}}).encode()).decode()
    return admin.route("page", {"page": data, "overwrite": 1}, "POST")


def content(page):
    column, table = ("`fulltext`", "#__content") if JOOMLA else ("post_content", "#__posts")
    return bytes.fromhex(database(f"SELECT HEX({column}) FROM {table} WHERE id = {page}")[0][0]).decode()


def address(page):
    return f"/index.php?option=com_content&view=article&id={page}" if JOOMLA else f"/?page_id={page}"


def drop(*pages):
    ids = ", ".join(str(int(page)) for page in pages)
    if JOOMLA:
        database(f"DELETE FROM #__content WHERE id IN ({ids}); DELETE FROM #__workflow_associations WHERE item_id IN ({ids}) AND extension = 'com_content.article'")
    else:
        wp("post", "delete", *[str(page) for page in pages], "--force")


SCREEN = "/administrator/index.php?option=com_ajax&plugin=syncel&group=system&format=html" if JOOMLA else "/wp-admin/themes.php?page=syncel-blocks"


def install():
    kind = "joomla" if JOOMLA else "wordpress"
    package = HERE.parent.parent / f"dist/{SLUG}-{kind}-{VERSION}.zip"
    if JOOMLA:
        run("cp", str(package), f"{TARGET}:/var/www/html/tmp/syncel.zip")
        shell("chown www-data: tmp/syncel.zip")
        run("exec", "-T", "-u", "www-data", TARGET, "php", "cli/joomla.php", "extension:install", "--path=tmp/syncel.zip", "-n")
        database("UPDATE #__extensions SET enabled = 1 WHERE element = 'syncel' AND folder = 'system'")  # Joomla installs plugins switched off
    else:
        run("cp", str(package), "wordpress:/var/www/html/syncel.zip")
        wp("plugin", "install", "/var/www/html/syncel.zip", "--force", "--activate", "--skip-plugins")  # also over a copy that ends every request


def log_mark():
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def php_log(since):
    time.sleep(1)  # Docker collects the output with a delay
    return subprocess.run([str(HERE / "lab/compose.sh"), "logs", "--no-log-prefix", "--since", since, TARGET], capture_output=True, text=True).stdout


def repair():
    shell(f"find {PLUGIN} -depth -name '*.fault' | while read -r f; do rm -rf \"${{f%.fault}}\"; mv \"$f\" \"${{f%.fault}}\"; done")


def hide(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault"', file)


def cut_short(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault" && head -c $(($(wc -c <"{PLUGIN}/$1.fault") / 2)) "{PLUGIN}/$1.fault" >"{PLUGIN}/$1"', file)


def inject(file, function):
    code = r"""[, $file, $function] = $argv;
        $code = preg_replace("/(function {$function}\([^{;]*\{)/", "$1 throw new \\Error('injected fault');", file_get_contents($file), 1, $n);
        $n === 1 || exit(1);
        rename($file, "$file.fault"); file_put_contents($file, $code);"""
    run("exec", "-T", TARGET, "php", "-r", code, f"{PLUGIN}/{file}", function)


def visitor():
    """Somebody who is not signed in."""
    session = object.__new__(Session)
    session.opener = yt.urllib.request.build_opener()
    return session


Session = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[TARGET]
PREFIX = shell("php -r 'include \"configuration.php\"; echo (new JConfig)->dbprefix;'").strip() if JOOMLA else "wp_"
if JOOMLA:
    yt.STYLE = int(database("SELECT id FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY home DESC, id LIMIT 1")[0][0])
    database("UPDATE #__guidedtours SET autostart = 0")
