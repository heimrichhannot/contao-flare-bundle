ARG PHP_VERSION=8.4
FROM dunglas/frankenphp:1-php${PHP_VERSION}

ARG HOST_UID=1000
ARG HOST_GID=1000

RUN install-php-extensions gd intl pdo_mysql zip bcmath \
    && apt-get update && apt-get install -y --no-install-recommends git unzip curl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY Caddyfile /etc/frankenphp/Caddyfile
COPY sandbox.ini /usr/local/etc/php/conf.d/zz-sandbox.ini

# Run as the host's UID/GID so files in the bind mounts belong to the developer.
RUN (getent group ${HOST_GID} >/dev/null || groupadd -g ${HOST_GID} sandbox) \
    && (getent passwd ${HOST_UID} >/dev/null || useradd -m -u ${HOST_UID} -g ${HOST_GID} -s /bin/bash sandbox) \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R ${HOST_UID}:${HOST_GID} /data /config

ENV COMPOSER_HOME=/composer
# Named volumes copy the ownership of these image paths, so create them owned by the host user.
RUN mkdir -p /composer /app/vendor /app/var /sandbox-bundle/vendor \
    && chown -R ${HOST_UID}:${HOST_GID} /composer /app /sandbox-bundle
ENV COMPOSER_MEMORY_LIMIT=-1
ENV GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0=*

USER ${HOST_UID}:${HOST_GID}
WORKDIR /app
