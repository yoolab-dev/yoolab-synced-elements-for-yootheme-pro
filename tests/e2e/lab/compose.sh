#!/usr/bin/env bash
# docker compose for this lab. Finds YOOtheme's zips (proprietary, never committed) in the nearest
# "yootheme" folder above the repository, or in YOOTHEME_ZIPS.
# LANE=<1 to 9>: a copy of the whole lab with its own containers, databases and address (127.0.0.2, 127.0.0.3, …; same ports).
# Suites change the same settings and files, so each one that runs at the same time as another needs a copy. Without LANE: the
# lab itself on localhost, for the load test and to look around. `LANE=<n> compose.sh down -v` removes a copy.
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
[[ "${LANE:-}" =~ ^[1-9]?$ ]] || { echo "lab: LANE is a number from 1 to 9" >&2; exit 2; }
[[ -z "${LANE:-}" ]] || export LAB_DB_OPTIONS="--innodb-flush-log-at-trx-commit=0"
export LAB_IP="127.0.0.$((${LANE:-0} + 1))"
exec docker compose -p "syncel-hardening-lab${LANE:+-$LANE}" -f "$here/docker-compose.yml" --profile tools "$@"
