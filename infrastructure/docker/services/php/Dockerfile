# hadolint global ignore=DL3008

# The build cache depends on the permissions of the build context files, which
# depend on the umask of the checkout (664 files with a 002 umask, 644 on the CI).
# They are copied as late as possible, so that a cache miss only rebuilds cheap steps.

FROM dunglas/frankenphp:1.14.2-php8.6.1 AS php-base

# mbstring is not built in the PHP 8.6 images anymore
RUN install-php-extensions \
        intl \
        mbstring \
        opcache \
        pdo_pgsql

# The PHP 8.6 images ship without PEAR, so install-php-extensions can't install
# PECL extensions anymore: PIE does it
# hadolint ignore=SC2086
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        unzip \
        uuid-dev \
    && curl -sSLf -o /usr/local/bin/pie https://github.com/php/pie/releases/download/1.6.4/pie.phar \
    && chmod +x /usr/local/bin/pie \
    && pie install --no-interaction "pecl/uuid:^1.3" \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS unzip uuid-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/* /usr/share/doc/* /usr/local/bin/pie "$XDG_CONFIG_HOME/pie"

ENV HOME=/home/app

WORKDIR /var/www

FROM php-base AS frontend

RUN setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp && \
    chmod -R 777 /data /config

COPY ./frontend/etc/. /etc/
COPY ./base/php.ini $PHP_INI_DIR/conf.d/app-base.ini
COPY ./frontend/php.ini $PHP_INI_DIR/conf.d/app-frontend.ini

CMD [ "frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]

EXPOSE 80

FROM php-base AS worker

# Remove caddy healthcheck inherited from frankenphp image
HEALTHCHECK NONE

COPY ./base/php.ini $PHP_INI_DIR/conf.d/app-base.ini

FROM php-base AS builder

SHELL ["/bin/bash", "-o", "pipefail", "-c"]

# Default toys
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        bash-completion \
        ca-certificates \
        curl \
        git \
        make \
        procps \
        unzip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/* /usr/share/doc/*

# Composer
COPY --from=composer/composer:2.11.4 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_MEMORY_LIMIT=-1

ADD https://raw.githubusercontent.com/symfony/symfony/refs/heads/8.1/src/Symfony/Component/Console/Resources/completion.bash /tmp/completion.bash

# Composer symfony/console version is too old, and doest not support "API version feature", so we remove it
# Hey, while we are at it, let's add some more completion
RUN sed /tmp/completion.bash \
        -e "s/{{ COMMAND_NAME }}/composer/g" \
        -e 's/"-a{{ VERSION }}"//g' \
        -e "s/{{ VERSION }}/1/g"  \
        > /etc/bash_completion.d/composer \
    && sed /tmp/completion.bash \
        -e "s/{{ COMMAND_NAME }}/console/g" \
        -e "s/{{ VERSION }}/1/g"  \
        > /etc/bash_completion.d/console

RUN mkdir /var/log/php \
    && chmod 777 /var/log/php

# Third party tools
ENV PATH="$PATH:/var/www/tools/bin"

# frankenphp defined the two following vars. But they are located in a folder
# not owned by the user (/data, and /config). Yarn needs it, and it must be
# shared between all containers instances! So let's override(reset) them to
# point to the user home directory (default values)
ENV XDG_DATA_HOME=
ENV XDG_CONFIG_HOME=

# We can't rely on \u: the container runs as the host's raw UID, which has no
# /etc/passwd entry, so bash would print "I have no name!" instead. Show
# "builder" normally, and "root" once elevated.
RUN cat >> /etc/bash.bashrc <<'EOF'
. /etc/bash_completion

PS1='\[\e[01;33m\]$([ "$EUID" = 0 ] && echo root || echo builder) \[\e[00;32m\]\w\[\e[0m\] '
EOF

# Config
COPY ./base/php.ini $PHP_INI_DIR/conf.d/app-base.ini
COPY ./builder/php.ini $PHP_INI_DIR/conf.d/app-builder.ini
