# shellcheck shell=bash disable=SC2034,SC2016
# Used by upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-synced-elements-for-yootheme-pro
lab="syncel-hardening-lab${LANE:+-$LANE}" # the containers are named after it; LANE: a copy, see lab/compose.sh
host="$([[ -n "${LANE:-}" ]] && echo "127.0.0.$((LANE + 1))" || echo localhost)"
# A name that starts with "wordpress" is a WordPress site, any other a Joomla site. The last two run the newest PHP.
declare -A base=([wordpress]="http://$host:8940" [joomla]="http://$host:8941" [joomla54]="http://$host:8942"
    [wordpress-php86]="http://$host:8943" [joomla-php85]="http://$host:8944")
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54 [wordpress-php86]=wordpress86 [joomla-php85]=joomla85)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { wp_on "${site:-wordpress}" "$@"; } # on the site the script works on
wp_on() { compose exec -T "wp-cli${1#wordpress}" wp "${@:2}" 2>/dev/null; } # <site> <arguments>: each WordPress site has its own wp-cli
prefix() { if [[ "$1" == wordpress* ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { # <site> [statement]: the statement, or stdin; #__ is the site's prefix
    local statement="${2-}"
    [[ $# -gt 1 ]] || statement="$(cat)"
    compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${statement//#__/$(prefix "$1")}"
}
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    said=
    if [[ "$1" == wordpress* ]]; then
        compose cp "$2" "$1:/var/www/html/plugin-test.zip" >/dev/null 2>&1
        said="$(compose exec -T "wp-cli${1#wordpress}" wp plugin install /var/www/html/plugin-test.zip --force --activate 2>&1)"
        compose exec -T "$1" rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)"
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'syncel' AND folder = 'system'"
    fi
}
side_by_side() { # <script> <site...>: the script for each site, all at the same time; the output comes site by site
    local script="$1" site out status=0 children
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Each suite cleans up after itself, so whoever stops this one stops those too.
    # shellcheck disable=SC2064 # the folder is known now
    trap "rm -rf '${out:?}'" EXIT
    trap 'mapfile -t children < <(pgrep -P "$(IFS=,; echo "${jobs[*]}")"); kill "${jobs[@]}" "${children[@]}" 2>/dev/null; wait; exit 1' INT TERM
    for site in "$@"; do
        BUILT=1 "$script" "$site" >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    trap - EXIT INT TERM
    return "$status"
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
runs() { # <site>: the versions under test, for the record of a run
    if [[ "$1" == wordpress* ]]; then
        echo "$1: WordPress $(wp_on "$1" core version), YOOtheme Pro $(wp_on "$1" theme get yootheme --field=version), PHP $(compose exec -T "$1" php -r 'echo PHP_VERSION;')"
    else
        # shellcheck disable=SC2016 # PHP code
        compose exec -T "$1" php -r 'define("_JEXEC", 1); require "libraries/src/Version.php";
            echo $argv[1], ": Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", YOOtheme Pro ", simplexml_load_file("templates/yootheme/templateDetails.xml")->version, ", PHP ", PHP_VERSION, "\n";' "$1"
    fi
}
silent() { # <site> <when> <a line of log_mark> [kinds]: since then PHP reported nothing about this plugin (its files, its name).
    # Counted: every kind, or only those named. What PHP says about other code is printed as a note. Only the sites on the
    # newest PHP report everything; the others keep their images' list, without notices and deprecations.
    local said ours kinds="${4:-Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error}" plugin='syncel|synced-elements|SyncedElements'
    said="$(log_since "$1" "$3" | { grep -oE 'PHP (Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error):.*' || true; } | sed -E 's/, referer: .*//' | sort | uniq -c | sort -rn)"
    ours="$({ grep -iE "$plugin" || true; } <<<"$said" | { grep -E "PHP ($kinds):" || true; })"
    { grep -viE "$plugin" || true; } <<<"$said" | sed -E "/^\$/d; s/^ *([0-9]+) /note $1 $2, PHP about other code, \\1 times: /"
    check "$1 $2: PHP reports nothing about the plugin" [ -z "$ours" ]
    [[ -z "$ours" ]] || sed -E 's/^ *([0-9]+) /    \1 times: /' <<<"$ours"
}
