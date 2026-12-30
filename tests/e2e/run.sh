#!/usr/bin/env bash
# Every suite on Synced Elements' own lab (tests/e2e/lab: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro).
# Start it once with tests/e2e/lab/setup.sh. Builds the plugin and installs it on the three sites first.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|all]   (default: all, one after the other)
#   BROWSER, PLAYWRIGHT_CLI: another browser, see suite.sh. faults.py and upgrade.sh run on their own.
set -euo pipefail
target="${1:-all}"
[[ "$target" =~ ^(wordpress|joomla|joomla54|all)$ ]] || { echo "e2e: unknown target '$target'" >&2; exit 2; }
sites="$target"
[[ "$target" != all ]] || sites="wordpress joomla joomla54"

# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
"$root/bin/build.sh" all 0.0.0-dev >/dev/null
for site in $sites; do
    install_zip "$site" "$root/dist/$slug-$([[ $site == wordpress ]] && echo wordpress || echo joomla)-0.0.0-dev.zip"
    switch "$site" on
done
sleep 3 # OPcache looks at files again every 2 s

status=0
for site in $sites; do
    echo "##### $site: over HTTP"
    python3 "$here/$([[ $site == wordpress ]] && echo wordpress || echo joomla).py" "$site" || { status=1; echo "FAIL $site: over HTTP"; }
    echo "##### $site: builder"
    TARGET="$site" "$here/builder.sh" || { status=1; echo "FAIL $site: builder"; }
done
exit "$status"
