#!/usr/bin/env bash
# Starts the e2e lab and installs YOOtheme Pro on its three sites. Safe to run again.
# Needs yootheme_{wp,j}_<version>.zip, see compose.sh.
#
# Usage: [YOOTHEME_VERSION=5.0.60] tests/e2e/lab/setup.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
packages="$(./compose.sh zips)"
for cms in wp j; do
    if [[ ! -f "$packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" ]]; then
        echo "lab: missing $packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" >&2
        exit 2
    fi
done

wait_for() { # <url>
    for _ in $(seq 60); do
        [[ "$(curl -sL -o /dev/null -w '%{http_code}' "$1")" == 200 ]] && return
        sleep 2
    done
    echo "lab: $1 does not answer" >&2
    exit 2
}

wordpress() {
    wp() { ./compose.sh exec -T wp-cli wp "$@" 2>/dev/null; }
    wait_for http://localhost:8940/wp-login.php
    wp core is-installed || wp core install --url=http://localhost:8940 --title="Synced Elements Lab" \
        --admin_user=admin --admin_password=yootheme-local-123 --admin_email=admin@example.test --skip-email
    wp theme install /pkg/yootheme_wp.zip --force --activate >/dev/null
    echo "lab: WordPress $(wp core version), YOOtheme $(wp theme get yootheme --field=version)"
}

joomla() { # <service> <port> <database>
    local prefix
    sql() { ./compose.sh exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }
    wait_for "http://localhost:$2/administrator/index.php"
    prefix="$(./compose.sh exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    # The Joomla 6 CLI refuses packages outside the site root.
    ./compose.sh cp "$packages/yootheme_j_$YOOTHEME_VERSION.zip" "$1:/var/www/html/tmp/yootheme_j.zip" 2>/dev/null
    ./compose.sh exec -T "$1" chown www-data:www-data tmp/yootheme_j.zip
    ./compose.sh exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/yootheme_j.zip -n >/dev/null
    ./compose.sh exec -T "$1" rm -f tmp/yootheme_j.zip
    sql "$3" "UPDATE ${prefix}template_styles SET home = IF(template = 'yootheme', '1', '0') WHERE client_id = 0"
    echo "lab: $1 $(./compose.sh exec -T -u www-data "$1" php cli/joomla.php --version -n | tr -d '\n'), YOOtheme style $(sql "$3" "SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
}

mkdir -p ../../../dist # or Docker creates it for the mount, owned by root
./compose.sh up -d --build --wait db wordpress wp-cli joomla joomla54 >/dev/null 2>&1
wordpress & wp_pid=$!
joomla joomla 8941 joomla6 & j6_pid=$!
joomla joomla54 8942 joomla54 & j54_pid=$!
failed=0
for pid in "$wp_pid" "$j6_pid" "$j54_pid"; do wait "$pid" || failed=1; done
exit "$failed"
