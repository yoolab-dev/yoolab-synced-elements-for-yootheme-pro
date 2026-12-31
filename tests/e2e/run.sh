#!/usr/bin/env bash
# Every suite on Synced Elements' own lab (tests/e2e/lab: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro, and
# WordPress and Joomla 6 once more on the newest PHP). Start it once with tests/e2e/lab/setup.sh. Builds the plugin and
# installs it first. PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that
# includes deprecations and notices.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
#   (default: all, at the same time; the output comes site by site)
#   BROWSER, PLAYWRIGHT_CLI: another browser, see suite.sh. What runs over HTTP needs no browser: it runs with Chrome only.
#   faults.py and upgrade.sh run on their own.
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
fi
echo "##### $target: builder"
TARGET="$target" "$here/builder.sh" || { status=1; echo "FAIL $target: builder"; }
silent "$target" "in the suites" "$since"
[[ "$failed" == 0 ]] && echo "PASS $target: PHP reported nothing about the plugin" || status=1
exit "$status"
