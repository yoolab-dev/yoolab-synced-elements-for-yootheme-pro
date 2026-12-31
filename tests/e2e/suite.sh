# shellcheck shell=bash disable=SC2034,SC2016
# Shared by the suites run.sh starts: one site of the lab (TARGET: a name of lib.sh), one browser.
# Browser steps go through `run-code`, the one command that playwright-cli and its Firefox/WebKit stand-in both have
# (PLAYWRIGHT_CLI: another program with the same commands).
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
TARGET="${TARGET:-wordpress}"
PLATFORM="$([[ "$TARGET" == wordpress* ]] && echo wordpress || echo joomla)"
BROWSER="${BROWSER:-chrome}"
PASS=yootheme-local-123
HERE="$here"
SITE="${base[$TARGET]}"
CLI="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
ENVS=() # for wp: -e "NAME=value"
fail=0

wp() { compose exec -T "${ENVS[@]}" "wp-cli${TARGET#wordpress}" wp --user=admin "$@" 2>/dev/null; }
joomla() { compose exec -T -u www-data "$TARGET" php cli/joomla.php "$@" 2>&1; }
db() { sql "$TARGET" "$1"; }
php_file() { compose exec -T "$TARGET" php "$@"; } # a script inside the container
put_file() { compose cp "$HERE/$1" "$TARGET:$2" >/dev/null 2>&1; }

check() { if [[ "$2" == *"$3"* ]]; then echo "PASS $1"; else echo "FAIL $1: got [$2], want [$3]"; fail=1; fi; }
lacks() { if [[ "$2" != *"$3"* ]]; then echo "PASS $1"; else echo "FAIL $1: [$2] contains [$3]"; fail=1; fi; }

if [[ "$PLATFORM" == joomla ]]; then
  # YOOtheme's default template style: its id differs between Joomla versions.
  STYLE="$(db "SELECT id FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY home DESC, id LIMIT 1")"
  LOGIN="$SITE/administrator/index.php"
  CUSTOMIZER="$LOGIN?option=com_ajax&p=customizer&templateStyle=$STYLE&format=html"
  # A fresh Joomla starts a welcome tour on the first admin login, which leaves the customizer.
  db "UPDATE #__guidedtours SET autostart = 0 WHERE autostart = 1"
else
  LOGIN="$SITE/wp-login.php"
  CUSTOMIZER="$SITE/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer"
fi

# --- One browser session per name, headless.
mkdir -p "$root/.playwright" # a playwright-cli workspace of its own
quote() { jq -Rsr 'rtrimstr("\n") | @json' <<<"$1"; }
code() { # <session> <body of an async function with page>: prints the result as JSON
  (cd "$root" && timeout 90 "$CLI" -s="$1" --raw run-code "async page => { $2 }" 2>/dev/null)
}
browser_open() { (cd "$root" && "$CLI" -s="$1" open about:blank >/dev/null 2>&1) || true; }
browser_close() { (cd "$root" && "$CLI" -s="$1" close >/dev/null 2>&1) || true; }
step() { # <session> <goto|fill|click|check|press|hover> <address, selector or key> [text]
  local what
  what="$(quote "$3")"
  case "$2" in
    # An unsaved customizer asks before it lets go of the page.
    goto)
      code "$1" "await page.goto($what, {timeout: 60000});"
      (cd "$root" && "$CLI" -s="$1" dialog-accept >/dev/null 2>&1) # the stand-in accepts it by itself
      ;;
    fill) code "$1" "await page.fill($what, $(quote "${4-}"), {timeout: 15000});" ;;
    press) code "$1" "await page.keyboard.press($what);" ;;
    click | check | hover) code "$1" "await page.$2($what, {timeout: 15000});" ;;
    *) echo "suite: unknown step $2" >&2; exit 2 ;;
  esac >/dev/null || true
}
eval_in() { # <session> <expression or function>: the value, strings without quotes
  code "$1" "return await page.evaluate($(quote "(() => { const it = ($2); return typeof it === 'function' ? it() : it; })()"));" | jq -r 'if type == "string" then . else tojson end' 2>/dev/null || true
}
wait_for() { # <session> <expression that becomes true> [seconds]
  code "$1" "await page.waitForFunction($(quote "$2"), null, {timeout: ${3:-30}000});" >/dev/null || true
}
sign_in() { # <session> <user> <password>
  step "$1" goto "$LOGIN"
  if [[ "$PLATFORM" == joomla ]]; then
    step "$1" fill '#mod-login-username' "$2"; step "$1" fill '#mod-login-password' "$3"; step "$1" click '#btn-login-submit'
  else
    step "$1" fill '#user_login' "$2"; step "$1" fill '#user_pass' "$3"; step "$1" click '#wp-submit'
  fi
  sleep 2
}
open_customizer() { # <session>
  step "$1" goto "$CUSTOMIZER"
  wait_for "$1" 'typeof window.yootheme?.http === "function"'
  [[ "$(eval_in "$1" 'typeof window.yootheme?.http')" == function ]] || { echo "FAIL $1: the customizer did not open"; exit 1; }
  sleep 1
}
