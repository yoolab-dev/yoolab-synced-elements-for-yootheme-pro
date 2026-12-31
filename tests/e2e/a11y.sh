#!/usr/bin/env bash
# The keyboard and axe-core on the same content, placed directly and shown through synced elements (a11y.e2e.js).
# TARGET: wordpress (default) or another site of lib.sh; run.sh starts it. axe-core needs `npm ci`.
# Exit: 0 = pass · 1 = fail · 75 = void, Chrome dropped a request to the lab (suite.sh): run.sh runs it again.
set -euo pipefail
# shellcheck source=tests/e2e/suite.sh
source "$(dirname "${BASH_SOURCE[0]}")/suite.sh"
S="syncel-a11y-$TARGET-$BROWSER"
axe="$root/node_modules/axe-core/axe.min.js"
[[ -f "$axe" ]] || { echo "a11y: $axe missing, run: npm ci" >&2; exit 2; }
work="$(mktemp -d)"
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    browser_close "$S"
    python3 "$HERE/a11y_pages.py" "$TARGET" drop >/dev/null 2>&1 || true
    rm -rf "${work:?}"
}
trap cleanup EXIT

sed_value() { # <text>: for the replacement side of s#…#…#, where & means "the match"
    local v="${1//\\/\\\\}"
    v="${v//&/\\&}"
    printf '%s' "${v//#/\\#}"
}
pages="$(python3 "$HERE/a11y_pages.py" "$TARGET" make)"
sed -e "s#DIRECT_URL#$(sed_value "$SITE$(jq -r .direct <<<"$pages")")#" -e "s#SYNCED_URL#$(sed_value "$SITE$(jq -r .synced <<<"$pages")")#" \
    -e "s#WANTED#$BROWSER#g" -e "s#AXE_PATH#$(sed_value "$axe")#" "$HERE/a11y.e2e.js" >"$work/a11y.js"
browser_open "$S"
out="$(cd "$root" && timeout 600 "$CLI" -s="$S" --raw run-code --filename="$work/a11y.js" 2>&1)" || true
answer="$(jq -c 'if type == "string" then fromjson else . end' <<<"$out" 2>/dev/null)" || answer=""
[[ -n "$answer" ]] || { echo "FAIL $TARGET a11y: no answer from the browser: ${out:0:1500}"; exit 1; }
jq -r '.notes[] | "note " + .' <<<"$answer"
jq -r '.results[] | if .pass then "PASS " + .name else "FAIL " + .name + ": " + .detail end' <<<"$answer"
if [[ "$(jq '.dropped | length' <<<"$answer")" != 0 ]]; then
    echo "VOID $TARGET a11y: Chrome dropped $(jq '.dropped | length' <<<"$answer") requests when a network address changed, the first $(jq -r '.dropped[0]' <<<"$answer")"
    exit 75
fi
[[ "$(jq '[.results[] | select(.pass | not)] | length' <<<"$answer")" == 0 && "$(jq '.results | length' <<<"$answer")" -gt 0 ]]
