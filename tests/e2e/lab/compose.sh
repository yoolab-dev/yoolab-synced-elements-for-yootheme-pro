#!/usr/bin/env bash
# docker compose for this lab. Finds YOOtheme's zips (proprietary, never committed) in the nearest
# "yootheme" folder above the repository, or in YOOTHEME_ZIPS.
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
dir="$here"
while [[ -z "${YOOTHEME_ZIPS:-}" && "$dir" != / ]]; do
    dir="$(dirname "$dir")"
    [[ ! -f "$dir/yootheme/yootheme_wp_$YOOTHEME_VERSION.zip" ]] || YOOTHEME_ZIPS="$dir/yootheme"
done
[[ -n "${YOOTHEME_ZIPS:-}" ]] || { echo "lab: yootheme_wp_$YOOTHEME_VERSION.zip not found; set YOOTHEME_ZIPS" >&2; exit 2; }
export YOOTHEME_ZIPS
[[ "${1:-}" != zips ]] || { echo "$YOOTHEME_ZIPS"; exit 0; }
exec docker compose -f "$here/docker-compose.yml" --profile tools "$@"
