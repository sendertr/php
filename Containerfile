# Development and CI image for sendertr/php.
#
# Build with:  podman build --build-arg PHP_VERSION=8.4 -t localhost/sendertr-php:8.4 -f Containerfile .
# (or simply `make image PHP=8.4`)

ARG PHP_VERSION=8.3

FROM docker.io/library/composer:2 AS composer

FROM docker.io/library/php:${PHP_VERSION}-cli

ARG PCOV_VERSION=1.0.12

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip $PHPIZE_DEPS; \
    pecl install "pcov-${PCOV_VERSION}"; \
    docker-php-ext-enable pcov; \
    apt-get purge -y --auto-remove $PHPIZE_DEPS; \
    rm -rf /var/lib/apt/lists/* /tmp/pear; \
    printf 'memory_limit=1G\nerror_reporting=E_ALL\ndisplay_errors=stderr\n' > /usr/local/etc/php/conf.d/zz-sendertr.ini; \
    php -m | grep -qx pcov

COPY --from=composer /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_CACHE_DIR=/composer-cache

WORKDIR /app
