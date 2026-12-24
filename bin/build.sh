#!/usr/bin/env bash
# Builds installable packages into dist/: yoolab-synced-elements-for-yootheme-pro-<cms>-<version>.zip
# and SHA256SUMS for the zips of this run. Replaces the Starter Plugin's
# Taskfile (no go-task needed).
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, 0.0.0-dev)
set -euo pipefail
# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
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
dist="$root/dist"
slug=yoolab-synced-elements-for-yootheme-pro
zips=()

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

# stage <cms> <folder> <module-glob...>: copies the plugin files and installs the runtime autoloader.
# WordPress: the folder is the plugin slug and must equal the Text Domain; it
# cannot change after the first release, since WordPress records active plugins by folder.
stage() {
    local cms="$1" folder="$2"
    shift 2
    local dir="$dist/$cms/$folder"

    rm -rf "$dir"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
    for file in "$root/build/$cms"/*; do
        # Folders (Joomla language/) are copied as they are.
        if [[ -d "$file" ]]; then
            cp -R "$file" "$dir/"
            continue
        fi
        sed -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file" > "$dir/$(basename "$file")"
    done

    # The root version is fixed: Composer would otherwise record the branch or tag name in vendor/.
    # Without the suffix, because Composer refuses ones like -ci.
    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    (cd "$dir" && COMPOSER_ROOT_VERSION="${version%%-*}" taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    # composer.json stays: it documents vendor/ (WordPress Plugin Check asks for it).
    rm "$dir/composer.lock"

    local zip="$dist/$slug-$cms-$version.zip"
    rm -f "$zip"
    # git does not keep empty folders: drop them, so a clone gives the same zip.
    find "$dir" -type d -empty -delete
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$cms" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    zips+=("$(basename "$zip")")
    echo "build: $zip"
}

case "$target" in
    wordpress) stage wordpress "$slug" syncel syncel-wordpress ;;
    joomla) stage joomla syncel syncel syncel-joomla ;;
    all)
        stage wordpress "$slug" syncel syncel-wordpress
        stage joomla syncel syncel syncel-joomla
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac

(cd "$dist" && sha256sum "${zips[@]}" > SHA256SUMS)
echo "build: $dist/SHA256SUMS"
