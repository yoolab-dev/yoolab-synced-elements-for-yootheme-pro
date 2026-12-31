#!/usr/bin/env bash
# Builds installable packages into dist/: yoolab-synced-elements-for-yootheme-pro-<cms>-<version>.zip.
# The WordPress zip installs into its slug folder, the Joomla one into plugins/system/syncel.
#
# Next to them, what a release needs (attach every file; the two update files never change their names, or installed
# sites do not hear about it):
#   <slug>-wordpress-update.json, yoolab-synced-elements-for-yootheme-pro-joomla-update.xml   what installed sites ask for a new version
#   <slug>-<cms>-<version>.cdx.json                                  SBOM: the list of what is inside (CycloneDX)
#   SHA256SUMS
#
# Usage: bin/build.sh [wordpress|joomla|all|wordpress-org] [version]   (default: all, 0.0.0-dev; DIST: other output folder)
#   wordpress-org: the WordPress package without the update checker, which WordPress.org forbids.
#
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
set -euo pipefail

# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

# Same file modes in the zips whatever the umask of the shell that builds.
umask 022

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
dist="${DIST:-$root/dist}"
slug=yoolab-synced-elements-for-yootheme-pro
repo="https://github.com/yoolab-dev/$slug"
wp_tested="7.2" # newest WordPress the release was tested on
severity=0      # of the vulnerability this version fixes: 0 none, 1 low, 2 medium, 3 high, 4 critical (Joomla's <security>)
# File times come from the last commit (SOURCE_DATE_EPOCH convention): the same commit gives the
# same bytes, and each release gets new times, so PHP's opcache (which compares mtimes) never keeps
# running the previous version after an update. A tree with uncommitted changes uses "now".
if epoch="$(git -C "$root" log -1 --format=%ct 2>/dev/null)" && [[ -z "$(git -C "$root" status --porcelain 2>/dev/null)" ]]; then
    :
else
    epoch="$(date -u +%s)"
fi
epoch="${SOURCE_DATE_EPOCH:-$epoch}"
date="$(date -u -d "@$epoch" +%Y-%m-%d)"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

header() { sed -n "s/^ \* $1: *//p" "$root/build/wordpress/$slug.php"; } # a WordPress plugin header

# stage <package> <folder> <module...>: copies the plugin files. No Composer step: modules/syncel/autoload.php loads the classes.
stage() {
    local package="$1" folder="$2"
    local cms="${package%-org}"
    shift 2
    local dir="$dist/$package/$folder"

    rm -rf "$dir"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/LICENSE" "$root/NOTICE" "$dir/"
    # Entry files (Joomla: manifest, services/, src/), with placeholders filled.
    cp -R "$root/build/$cms/." "$dir/"
    while IFS= read -r -d '' file; do
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' --include='*.txt' || true)

    if [[ "$package" == wordpress-org ]]; then
        rm "$dir/modules/syncel-wordpress/src/Updates.php"
        sed -i '/^ \* Update URI:/d' "$dir/$slug.php"
    fi

    [[ "$cms" != joomla ]] || relabel_gpl "$dir"

    local zip="$dist/$slug-$package-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$package" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    echo "build: $zip"
}

# relabel_gpl <dir>: the Joomla package is distributed under GPL-2.0-or-later, because the Joomla
# Extensions Directory lists GPL extensions only. The source stays MIT, which allows that. Every
# Joomla zip is relabelled, not a directory-only copy: the update feed serves the same files. GPL text
# (LICENSE.txt) instead of the MIT LICENSE, a GPL notice and a _JEXEC guard in every PHP file (JED
# rules PH1 and PH2), the manifest <license> tag, and a NOTICE that says so.
relabel_gpl() {
    local dir="$1" file after
    local license='GNU General Public License version 2 or later; see LICENSE.txt'
    local notice="/**\\n * Yoolab Synced Elements for YOOtheme Pro\\n *\\n * @copyright (C) 2026 Yoolab\\n * @license   $license\\n */"
    local guard='^\\?defined\(.?_JEXEC.?\) or (die|exit);'

    rm "$dir/LICENSE"
    while IFS= read -r -d '' file; do
        # Files shared with WordPress carry a guard for both; here the plain Joomla one.
        sed -i -E "s/^defined\('_JEXEC'\) \|\| (defined\('ABSPATH'\) \|\| )?exit\(\);/defined('_JEXEC') or die;/" "$file"
        sed -i "1s|^<?php\$|<?php\n$notice|" "$file"
        if ! grep -qE "$guard" "$file"; then
            # After the namespace (or the declare) line: both must stay the file's first statements.
            after='^ \*/$'
            if grep -q '^namespace [^;]*;$' "$file"; then
                after='^namespace [^;]*;$'
            elif grep -q '^declare(strict_types=1);$' "$file"; then
                after='^declare(strict_types=1);$'
            fi
            sed -i "0,\\|$after|s||&\n\n\\\\defined('_JEXEC') or die;|" "$file"
        fi
        grep -qE "$guard" "$file" || { echo "build: no _JEXEC guard in $file" >&2; exit 1; }
        grep -qF "@license   $license" "$file" || { echo "build: no GPL notice in $file" >&2; exit 1; }
    done < <(find "$dir" -name '*.php' -print0)

    sed -i "s|<license>MIT</license>|<license>$license</license>|; s|<filename>LICENSE</filename>|<filename>LICENSE.txt</filename>|" "$dir/syncel.xml"
    grep -qF "<license>$license" "$dir/syncel.xml" || { echo "build: manifest licence not relabelled" >&2; exit 1; }
    {
        echo 'Yoolab Synced Elements for YOOtheme Pro (Joomla package)'
        echo 'This package is distributed under the GNU General Public License, version 2 or later (see'
        echo 'LICENSE.txt). Its source code is also available under the MIT License at'
        echo "https://github.com/yoolab-dev/$slug."
        echo
        sed -n '/^Third-party material/,$p' "$root/NOTICE"
    } > "$dir/NOTICE"
}

# The WordPress update file, read by Updates.php.
update_json() {
    jq -n --arg version "$version" --arg sha256 "$(sha256sum "$dist/$slug-wordpress-$version.zip" | cut -d' ' -f1)" \
        --arg requires "$(header 'Requires at least')" --arg php "$(header 'Requires PHP')" --arg tested "$wp_tested" \
        '{version: $version, sha256: $sha256, requires: $requires, requires_php: $php, tested: $tested}' \
        >"$dist/$slug-wordpress-update.json"
    echo "build: $dist/$slug-wordpress-update.json"
}

# sbom <cms>: the runtime packages of composer.lock (none today: the plugin has no third-party code).
sbom() {
    local license=MIT
    [[ "$1" == wordpress ]] || license=GPL-2.0-or-later # see relabel_gpl
    jq --arg license "$license" --arg name "$slug-$1" --arg version "$version" --arg repo "$repo" \
        --arg sha256 "$(sha256sum "$dist/$slug-$1-$version.zip" | cut -d' ' -f1)" --arg time "$(date -u -d "@$epoch" +%FT%TZ)" '
        [.packages[] | {type: "library", "bom-ref": "pkg:composer/\(.name)@\(.version)", name, version,
            purl: "pkg:composer/\(.name)@\(.version)", licenses: [(.license // [])[] | {license: {name: .}}]}] as $libraries
        | {bomFormat: "CycloneDX", specVersion: "1.6", version: 1,
            metadata: {timestamp: $time, component: {type: "application", "bom-ref": "plugin", name: $name, version: $version,
                licenses: [{license: {id: $license}}], hashes: [{alg: "SHA-256", content: $sha256}],
                externalReferences: [{type: "vcs", url: $repo}]}},
            components: $libraries,
            dependencies: [{ref: "plugin", dependsOn: [$libraries[]["bom-ref"]]}]}' \
        "$root/composer.lock" >"$dist/$slug-$1-$version.cdx.json"
    echo "build: $dist/$slug-$1-$version.cdx.json"
}

# update_xml: the feed the manifest's <updateservers> points to. Minimums match build/joomla/script.php,
# the only guard for a zip installed by hand.
# The last security release (bin/last-security-release.xml, if there was one) stays listed after this one: Joomla then marks
# the update as a security fix for sites that skipped it, and still offers it to a site whose PHP is too old for this one.
# <targetplatform> is a pattern for the start of the site's version: it names the lines Joomla still maintains, 5.4 and 6
# from 6.2 on, and no other. The exact patch of each line is the installer's check (build/joomla/script.php).
update_xml() {
    local zip="$slug-joomla-$version.zip"
    local sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat >"$dist/yoolab-synced-elements-for-yootheme-pro-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Yoolab Synced Elements for YOOtheme Pro</name>
        <description>Yoolab Synced Elements for YOOtheme Pro $version</description>
        <element>syncel</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">$repo/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">$repo/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.[2-9])\."/>
        <php_minimum>$(header 'Requires PHP')</php_minimum>
        <security>$severity</security>
    </update>
$(cat "$root/bin/last-security-release.xml" 2>/dev/null || true)
</updates>
XML
    echo "build: $dist/yoolab-synced-elements-for-yootheme-pro-joomla-update.xml"
}

wordpress() { # one command per line: in a list with && a failure inside a function would go unnoticed
    stage wordpress "$slug" syncel syncel-wordpress
    update_json
    sbom wordpress
}
joomla() {
    stage joomla syncel syncel syncel-joomla
    update_xml
    sbom joomla
}

mkdir -p "$dist"
case "$target" in
    wordpress | joomla) "$target" ;;
    all)
        wordpress
        joomla
        ;;
    wordpress-org) # for their form, never for a GitHub release: no checksums, no feed
        stage wordpress-org "$slug" syncel syncel-wordpress
        exit 0
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all|wordpress-org)" >&2
        exit 2
        ;;
esac

# Checksums of this version's files, for whoever downloads them.
files=()
[[ "$target" == joomla ]] || files+=("$slug-wordpress-$version.zip" "$slug-wordpress-$version.cdx.json" "$slug-wordpress-update.json")
[[ "$target" == wordpress ]] || files+=("$slug-joomla-$version.zip" "$slug-joomla-$version.cdx.json" yoolab-synced-elements-for-yootheme-pro-joomla-update.xml)
(cd "$dist" && sha256sum "${files[@]}" >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
