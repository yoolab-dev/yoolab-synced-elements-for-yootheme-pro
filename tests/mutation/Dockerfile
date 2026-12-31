# PHP 8.4 (the plugin's minimum) with pcov, the coverage driver that mutation testing needs.
# Used by tests/mutation/run.sh on machines whose own PHP has no coverage driver; CI installs pcov itself.
#
# The base is the lab's WordPress image: it is already on the machine and it still carries the compiler, so
# nothing else is pulled. Built without a context, so there is nothing to ignore:
#   docker build --tag <name> - <tests/mutation/Dockerfile
FROM wordpress:7.2.0-php8.4-apache@sha256:0e2cddfaa14243973d6954a01d82f73e6c493cb350b4458a1a9230694118b311

ARG PCOV_VERSION=1.0.12
ARG PCOV_SHA256=23255c8c9335a9636ccb743f5302436a97a582a0bbde9869485be911bbc15da8

# The checksum pins the bytes, the version only names them. The last line fails the build if pcov does not load.
RUN set -eux; \
    curl -fsSL -o /tmp/pcov.tgz "https://pecl.php.net/get/pcov-${PCOV_VERSION}.tgz"; \
    echo "${PCOV_SHA256}  /tmp/pcov.tgz" | sha256sum -c -; \
    pecl install /tmp/pcov.tgz; \
    docker-php-ext-enable pcov; \
    rm -rf /tmp/pcov.tgz /tmp/pear; \
    # The base hides notices and deprecations (a production site) and keeps PHP's 128M: tests want neither.
    printf 'error_reporting = E_ALL\nmemory_limit = -1\n' >/usr/local/etc/php/conf.d/zz-tests.ini; \
    php -r 'exit(extension_loaded("pcov") && phpversion("pcov") === getenv("PCOV_VERSION") ? 0 : 1);'

WORKDIR /app
# Not root. run.sh starts the container as the calling user anyway, on a copy of the repo that it mounts read-only.
USER www-data
# The base starts Apache and copies WordPress: neither belongs here.
ENTRYPOINT []
CMD ["php", "-v"]
