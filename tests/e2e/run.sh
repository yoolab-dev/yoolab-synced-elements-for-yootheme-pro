#!/usr/bin/env bash
# Every suite on Synced Elements' own lab (tests/e2e/lab: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro, and
# WordPress and Joomla 6 once more on the newest PHP). Start it once with tests/e2e/lab/setup.sh. Builds the plugin and
# installs it first. PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that
# includes deprecations and notices.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
#   (default: all, at the same time; the output comes site by site)
#   LANE=<n>: on a copy of the lab (lab/compose.sh), so that several browsers can run at the same time.
#   BUILT=1: dist/ holds the build already; needed then, because they share it.
#   BROWSER, PLAYWRIGHT_CLI: another browser, see suite.sh. What runs over HTTP needs no browser: it runs with Chrome only.
#   faults.py and upgrade.sh run on their own. axe-core comes with `npm ci`.
set -euo pipefail
target="${1:-all}"
[[ "$target" =~ ^(wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all)$ ]] || { echo "e2e: unknown target '$target'" >&2; exit 2; }

# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
[[ -n "${BUILT:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null # the sites share dist/
if [[ "$target" == all ]]; then
    side_by_side "${BASH_SOURCE[0]}" wordpress joomla joomla54 wordpress-php86 joomla-php85
    exit
fi
cms="$([[ "$target" == wordpress* ]] && echo wordpress || echo joomla)"
runs "$target"
since="$(log_mark "$target")"
install_zip "$target" "$root/dist/$slug-$cms-0.0.0-dev.zip"
switch "$target" on
sleep 3 # OPcache looks at files again every 2 s

status=0
if [[ "${BROWSER:-chrome}" == chrome ]]; then
    echo "##### $target: over HTTP"
    python3 "$here/$cms.py" "$target" || { status=1; echo "FAIL $target: over HTTP"; }
    python3 "$here/large_site.py" "$target" || { status=1; echo "FAIL $target: one element on thousands of pages"; }
fi
browser_suite() { # <name> <script>: a void run (status 75, see suite.sh) proves nothing and is repeated; no other failure is
    local try code out
    echo "##### $target: $1"
    for try in 1 2 3; do
        code=0
        out="$(TARGET="$target" "$here/$2" 2>&1)" || code=$?
        [[ $code == 75 ]] || break
        echo "  void run $try of 3: ${out//$'\n'/$'\n'  void run $try of 3: }"
    done
    [[ $code == 75 ]] && echo "FAIL $target: $1, void three times: too many containers start and stop on this machine" || echo "$out"
    [[ $code == 0 ]] || { status=1; echo "FAIL $target: $1"; }
}
browser_suite builder builder.sh
browser_suite "the same content, direct and synced (keyboard, axe-core)" a11y.sh
silent "$target" "in the suites" "$since"
[[ "$failed" == 0 ]] && echo "PASS $target: PHP reported nothing about the plugin" || status=1
exit "$status"
