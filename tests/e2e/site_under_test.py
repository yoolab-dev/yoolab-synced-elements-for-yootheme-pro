"""One lab site as the tests see it: the installed plugin, its database, faults in its files, an administrator."""

import base64
import json
import os
import re
import secrets
import signal
import subprocess
import sys
import time
from functools import cache
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

HERE = Path(__file__).parent
TARGET = sys.argv[1]
JOOMLA = not TARGET.startswith("wordpress")  # as in lib.sh: a name that starts with "wordpress" is a WordPress site
VERSION = os.environ.get("VERSION", "0.0.0-dev")
SLUG = "yoolab-synced-elements-for-yootheme-pro"
PLUGIN = "plugins/system/syncel" if JOOMLA else f"wp-content/plugins/{SLUG}"
ENTRY = "src/Extension/Syncel.php"
SITES = {"wordpress": ("wordpress", 8940), "joomla": ("joomla6", 8941), "joomla54": ("joomla54", 8942), "wordpress-php86": ("wordpress86", 8943), "joomla-php85": ("joomla85", 8944)}
DATABASE, PORT = SITES.get(TARGET) or sys.exit(f"unknown site {TARGET}: one of {', '.join(SITES)}")
HOST = f"http://127.0.0.{int(os.environ['LANE']) + 1}" if os.environ.get("LANE") else "http://localhost"  # a copy of the lab, see lab/compose.sh
passed = failed = 0
signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))  # so that a stopped run cleans up and repairs the site too


def check(name, ok, detail=""):
    global passed, failed
    if ok:
        passed += 1
    else:
        failed += 1
        print(f"FAIL  {TARGET} {name}  -> {str(detail)[:400]}", flush=True)


def command(*args, input=None):
    done = subprocess.run(args, capture_output=True, text=True, input=input, stdin=None if input is not None else subprocess.DEVNULL)
    if done.returncode:
        raise RuntimeError(f"{args}: {done.stdout[-400:]} {done.stderr[-600:]}")
    return done.stdout


def run(*args):
    return command(str(HERE / "lab/compose.sh"), *args)


@cache
def container(service):
    return run("ps", "-q", service).strip() or sys.exit(f"lab: {service} is not running (start it with tests/e2e/lab/setup.sh)")


def inside(*args, service=TARGET, user="", input=None):
    """Runs a command in a container of the lab; Docker itself needs half the time `compose exec` does, and there are a thousand of them."""
    return command("docker", "exec", *(["-i"] if input is not None else []), "--user", user, container(service), *args, input=input)


def shell(script, *args):
    return inside("sh", "-c", script, "sh", *args)


def wp(*args):
    return inside("wp", *args, service="wp-cli" + TARGET.removeprefix("wordpress"))  # each WordPress site has its own wp-cli


def database(statement):
    """Rows of one statement as lists of text; #__ is the site's prefix."""
    out = inside("mariadb", "-uroot", "-plab-local", DATABASE, "-N", "--raw", service="db", input=statement.replace("#__", PREFIX))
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


def new_page(title, *elements, whole=None):
    """A published page (Joomla: article) with a builder layout, of these elements in one section or a whole layout; its id."""
    content = stored(whole or layout(*elements))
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
        inside("php", "cli/joomla.php", "extension:install", "--path=tmp/syncel.zip", "-n", user="www-data")
        database("UPDATE #__extensions SET enabled = 1 WHERE element = 'syncel' AND folder = 'system'")  # Joomla installs plugins switched off
    else:
        run("cp", str(package), f"{TARGET}:/var/www/html/syncel.zip")
        wp("plugin", "install", "/var/www/html/syncel.zip", "--force", "--activate", "--skip-plugins")  # also over a copy that ends every request


def installed():
    """Is the plugin on the site and switched on: on Joomla its row, on WordPress its files and the list of active plugins."""
    if JOOMLA:
        return bool(database("SELECT extension_id FROM #__extensions WHERE element = 'syncel' AND folder = 'system' AND enabled = 1"))
    active = database("SELECT option_value FROM #__options WHERE option_name = 'active_plugins'")
    return shell(f"test -d {PLUGIN} && echo yes || true").strip() == "yes" and bool(active) and f"{SLUG}/" in active[0][0]


def log_mark():
    """Writes a line of its own into the site's log."""
    line = f"e2e-mark-{secrets.token_hex(8)}"
    shell('echo "$1" >/proc/1/fd/2', line)
    return line


def php_log(start):
    """What was logged since that line. Docker collects the output with a delay: a second line, written now, shows that nothing is missing."""
    end = log_mark()
    for _ in range(200):
        done = subprocess.run(["docker", "logs", "--since", "10m", container(TARGET)], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=True)
        if start in done.stdout and end in done.stdout:
            return done.stdout.split(start, 1)[1].split(end, 1)[0]
        time.sleep(0.05)
    raise RuntimeError("the site's log does not show the lines written into it")


def look_at_files(every_request):
    """PHP looks at changed files every 2 s, and faults.py changes them all the time. Everything else runs with that default, as real sites do:
    it counts in the load test and in an update."""
    ini = "/usr/local/etc/php/conf.d/zz-e2e.ini"
    shell(f"echo opcache.revalidate_freq=0 >{ini}" if every_request else f"rm -f {ini}")
    shell("apache2ctl graceful 2>/dev/null")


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
    inside("php", "-r", code, f"{PLUGIN}/{file}", function)


def visitor():
    """Somebody who is not signed in."""
    session = object.__new__(Session)
    session.opener = yt.urllib.request.build_opener()
    return session


Session = type("Session", (yt.JoomlaSession if JOOMLA else yt.Session,), {"BASE": f"{HOST}:{PORT}"})
PREFIX = shell("php -r 'include \"configuration.php\"; echo (new JConfig)->dbprefix;'").strip() if JOOMLA else "wp_"
if JOOMLA:
    yt.STYLE = int(database("SELECT id FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY home DESC, id LIMIT 1")[0][0])
    database("UPDATE #__guidedtours SET autostart = 0")
