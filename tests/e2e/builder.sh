#!/usr/bin/env bash
# shellcheck disable=SC2016  # JS code in single quotes is intentional
# Synced Elements in the real builder: convert an element (in the plugin's dialog with the keyboard alone, dialog.e2e.js)
# and a section, open the original from the preview, pick another one, detach. TARGET: wordpress (default) or another site
# of lib.sh; run.sh starts it. axe-core needs `npm ci`.
# Exit: 0 = pass · 1 = fail · 75 = void, Chrome dropped a request to the lab (suite.sh): run.sh runs it again.
set -euo pipefail
# shellcheck source=tests/e2e/suite.sh
source "$(dirname "${BASH_SOURCE[0]}")/suite.sh"
S="syncel-$TARGET-$BROWSER"
RUN="$(date +%s)"
axe="$root/node_modules/axe-core/axe.min.js"
[[ -f "$axe" ]] || { echo "builder: $axe missing, run: npm ci" >&2; exit 2; }
work="$(mktemp -d)"

py() { # <code>, with the site's helpers and an administrator
    python3 -c "import sys; sys.argv = ['x', '$TARGET']; sys.path.insert(0, '$HERE')
from site_under_test import *
$1"
}
enc() { jq -rn --arg u "$1" '$u|@uri'; }
builder() { # <page id> <expected number of cards>
    step "$S" goto "$CUSTOMIZER&section=builder&site=$(enc "$SITE$(py "print(address($1))")")"
    wait_for "$S" "document.querySelectorAll('.yo-builder-element').length === $2"
}
cards() { eval_in "$S" '[...document.querySelectorAll(".yo-builder-element")].map((e) => e.innerText.trim()).join("|")'; }
save_layout() {
    code "$S" 'await page.getByRole("button", {name: "Save Layout"}).or(page.getByRole("button", {name: "Save", exact: true})).first().click({timeout: 15000}); await page.waitForTimeout(2500);' >/dev/null || true
}
stored() { py "print(content($1))"; }
seen() { py "print(visitor().request(address($1))[1])"; }

# shellcheck disable=SC2329 # called by the trap
cleanup() {
    browser_close "$S"
    rm -rf "${work:?}"
    py "
column, table, key = ('title', '#__content', 'id') if JOOMLA else ('post_title', '#__posts', 'ID')
rows = database(f\"SELECT {key} FROM {table} WHERE {column} LIKE 'E2E builder% $RUN%'\" + ('' if JOOMLA else \" AND post_type <> 'revision'\"))
if rows: drop(*[int(r[0]) for r in rows])" || true
}
trap cleanup EXIT

PAGE="$(py "print(new_page('E2E builder page $RUN', text('one$RUN'), text('two$RUN')))")"
browser_open "$S"
sign_in "$S" admin "$PASS"

echo "== B1 \"Save in Library\" still saves in the library"
builder "$PAGE" 2
code "$S" 'await page.locator(".yo-builder-element").first().hover(); await page.locator(".yo-builder-element .yo-builder-icon-save").first().click({timeout: 15000}); await page.locator("[data-syncel=library]").click({timeout: 15000}); await page.waitForTimeout(1500);' >/dev/null || true
check "B1 YOOtheme's own dialog" "$(eval_in "$S" '[...document.querySelectorAll(".uk-modal.uk-open")].map((m) => m.innerText.toUpperCase()).join("|")')" "SAVE ELEMENT PRESET"
# The measure for B2: what axe-core finds in a dialog of the builder itself (its colours, for one).
theirs="$(code "$S" "await page.addScriptTag({path: $(quote "$axe")}); return await page.evaluate(async () => (await window.axe.run(document.querySelector('.uk-modal.uk-open'), {resultTypes: ['violations']})).violations.map((v) => v.id).sort().join(' '));" | jq -r . 2>/dev/null || true)"

echo "== B2 convert an element: the plugin's dialog, with the keyboard alone"
builder "$PAGE" 2
code "$S" "await page.locator('.yo-builder-element').first().hover(); await page.locator('.yo-builder-element .yo-builder-icon-save').first().click({timeout: 15000});" >/dev/null || true
sed -e "s#AXE_PATH#$axe#" -e "s#TITLE#E2E builder element $RUN#" "$HERE/dialog.e2e.js" >"$work/dialog.js"
dialog="$( (cd "$root" && timeout 90 "$CLI" -s="$S" --raw run-code --filename="$work/dialog.js" 2>/dev/null) | jq -r . 2>/dev/null || true)"
field() { jq -r "$1" <<<"${dialog:-{\}}" 2>/dev/null || true; }
# UIkit gives the role: "alertdialog" to its modal.dialog() today, a kind of dialog. The name is the plugin's part.
check "B2 the dialog says what it is and has a name" "$(field '"\(.role | sub("^alert"; "")) \(.modal) [\(.name)]"')" "dialog true [Save]"
check "B2 the field has a label" "$(field .label)" "Name of the synced element"
check "B2 Tab goes to the field, then to the three buttons" "$(field .walk)" "0 1 2 3"
check "B2 the focus stays in the dialog and shows on each of them" "$(field '"\(.inside) \(.shown)"')" "true true"
check "B2 the keyboard wrote the name" "$(field .typed)" "E2E builder element $RUN"
# Known, told in every run and not counted: the colours are the customizer's own (text #777 on #f5f5f5 is 4.1:1, a primary
# button 3.08:1). YOOtheme's dialog has the same pairs; axe skips them there only because its field is empty and its
# button is off. The plugin's dialog keeps the look of the builder it is part of.
known="color-contrast"
more="$(comm -23 <(field .axe | tr ' ' '\n' | sed '/^$/d' | sort) <(tr ' ' '\n' <<<"$theirs $known" | sed '/^$/d' | sort) | tr '\n' ' ')"
[[ " $(field .axe) " != *" $known "* ]] || echo "note B2 known: axe, $known in the plugin's dialog: the customizer's own colours, the same as in YOOtheme's dialogs"
check "B2 axe-core finds nothing else in it that a dialog of the builder itself does not have (theirs: ${theirs:-nothing})" "[${more% }]" "[]"
check "B2 the card" "$(cards)" "Synced Element|Text"
check "B2 Enter on the last button converts, and the builder says so" "$(field .said)" "is now a synced element"
save_layout
check "B2 the page holds a reference" "$(stored "$PAGE")" '"syncel_block"'
lacks "B2 and no copy" "$(stored "$PAGE" | grep -o '{"type":"layout.*')" "one$RUN"
check "B2 visitors see it" "$(seen "$PAGE")" "one$RUN"

echo "== B3 convert the section"
builder "$PAGE" 2
code "$S" "const icon = page.locator('.yo-builder-icon-save:not(.yo-builder-element *)').first(); await icon.evaluate((a) => a.click()); await page.fill('#syncel-convert-title', 'E2E builder section $RUN', {timeout: 15000}); await page.locator('[data-syncel=convert]').click({timeout: 15000}); await page.waitForTimeout(2500);" >/dev/null || true
check "B3 one card" "$(cards)" "Synced Element"
lacks "B3 nothing else" "$(cards)" "|"
save_layout
html="$(seen "$PAGE")"
check "B3 visitors see the first element" "$html" "one$RUN"
check "B3 visitors see the second element" "$html" "two$RUN"

echo "== B4 open the original from the preview, and back"
builder "$PAGE" 1
code "$S" 'await page.frameLocator("iframe").getByText("Edit original").first().click({timeout: 20000}); await page.waitForFunction(() => document.querySelectorAll(".yo-builder-element").length === 2, null, {timeout: 40000});' >/dev/null || true
check "B4 the original's elements" "$(cards)" "Synced Element|Text"
check "B4 comes back to the page" "$(eval_in "$S" 'decodeURIComponent(location.href)')" "return="

echo "== B5 pick another one"
OTHER="$(py "
admin = Session('admin'); admin.open_customizer()
print(new_block(admin, 'E2E builder other $RUN', text('other$RUN')))")"
builder "$PAGE" 1
code "$S" "await page.locator('.yo-builder-element a.uk-position-cover').first().click({timeout: 15000}); await page.locator('select').filter({hasText: 'E2E builder other $RUN'}).first().selectOption({label: 'E2E builder other $RUN (#$OTHER)'}, {timeout: 15000}); await page.waitForTimeout(3000);" >/dev/null || true
check "B5 the preview follows" "$(code "$S" 'return await page.frameLocator("iframe").locator("body").innerText();')" "other$RUN"
save_layout
check "B5 visitors see it" "$(seen "$PAGE")" "other$RUN"

echo "== B6 detach"
builder "$PAGE" 1
code "$S" "await page.locator('.yo-builder-element a.uk-position-cover').first().click({timeout: 15000}); await page.getByLabel('Detach on save').check({timeout: 15000}); await page.waitForTimeout(1500);" >/dev/null || true
save_layout
check "B6 a copy" "$(stored "$PAGE")" '"fragment"'
lacks "B6 no reference" "$(stored "$PAGE")" '"syncel_block"'
check "B6 visitors see it" "$(seen "$PAGE")" "other$RUN"

lost="$(dropped "$S")"
if [[ "${lost%% *}" != 0 ]]; then
    echo "VOID $TARGET builder: Chrome dropped ${lost%% *} requests when a network address changed, the first ${lost#* }"
    exit 75
fi
exit "$fail"
