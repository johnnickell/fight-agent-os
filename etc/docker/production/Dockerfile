# syntax=docker/dockerfile:1
FROM node@sha256:55fb5f5a527ea2c5c4a95f963e48ef90aa38c7b346054fdc8ee9957a2b55d205 AS client
WORKDIR /app
COPY client/ client/
COPY packages/react/ packages/react/
RUN mkdir -p .runs/build/reports/client \
    && cd client \
    && npm ci --no-audit --no-fund \
    && npm run package-build \
    && npm run build

FROM php:8.5.14-fpm-bookworm@sha256:8d7da055fe7a7992630ce226c5b8845000a465c602a5170cbe0064345a9109d1 AS php-base
FROM php-base AS dependencies
COPY --from=composer:2.11.2@sha256:5bcb28b8d0edc4091125f8218f9d088f998bdfc843f8fbb9a4beb4dcd8625684 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install --yes --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install -j2 pdo_pgsql
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts --no-autoloader
COPY config/ config/
COPY scripts/ scripts/
COPY src/ src/
RUN composer dump-autoload --optimize --no-plugins --no-scripts \
    && php scripts/openapi.php export \
    && php scripts/validations.php export \
    && composer install --no-dev --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts \
    && composer check-platform-reqs --no-dev \
    && composer licenses --no-dev --format=json > composer-licenses.json \
    && find vendor -mindepth 3 -maxdepth 3 -type d \( -name tests -o -name .github \) -exec rm -rf {} + \
    && chmod -R g+rX var/openapi var/validations

FROM php-base
RUN apt-get update \
    && apt-get install --yes --no-install-recommends ca-certificates libpq5 nginx \
    && apt-get purge --yes --auto-remove $PHPIZE_DEPS \
    && mkdir -p /usr/share/fight/php-licenses \
    && tar -xf /usr/src/php.tar.xz -C /usr/share/fight/php-licenses --wildcards '*/LICENSE*' '*/COPYING*' '*/NOTICE*' \
    && rm -rf /var/lib/apt/lists/* /var/www/html/* /usr/src/php.tar.xz* /usr/local/include \
        /usr/local/bin/docker-php-* /usr/local/bin/phpize /usr/local/bin/php-config \
        /usr/local/bin/pear /usr/local/bin/peardev /usr/local/bin/pecl /usr/local/bin/phar* \
    && find /usr/local/lib/php -mindepth 1 -maxdepth 1 ! -name extensions -exec rm -rf {} + \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm "$PHP_INI_DIR/php.ini-development" \
    && install -d -m 0755 /etc/fight
COPY --from=dependencies /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=dependencies /usr/local/etc/php/conf.d/docker-php-ext-pdo_pgsql.ini /usr/local/etc/php/conf.d/
COPY --chmod=0644 etc/docker/php/runtime-secrets.php /usr/local/etc/php/
COPY --chmod=0644 etc/docker/php/runtime-secrets.ini etc/docker/production/production.ini /usr/local/etc/php/conf.d/
COPY --chmod=0644 etc/docker/production/nginx.conf etc/docker/production/php-fpm.conf etc/docker/production/startup.php /etc/fight/
COPY --chmod=0755 etc/docker/production/start /usr/local/bin/fight-production
WORKDIR /app
COPY LICENSE composer.json composer.lock cli-config.php migrations.php ./
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY resources/passwords/ resources/passwords/
COPY scripts/console.php scripts/installation_capability_probe.php scripts/managed_policy.php scripts/
COPY src/ src/
COPY templates/ templates/
COPY --from=dependencies /app/vendor/ vendor/
COPY --from=dependencies --chown=0:33 /app/var/openapi/ var/openapi/
COPY --from=dependencies --chown=0:33 /app/var/validations/ var/validations/
COPY --from=client /app/var/client/build/ var/client/build/
COPY --from=client /app/client/package-lock.json /app/packages/react/LICENSE /usr/share/fight/client/
COPY --from=dependencies /app/composer-licenses.json /usr/share/fight/
RUN mkdir -p var/storage var/scheduler \
    && chown 33:33 var/storage var/scheduler \
    && chmod 0700 var/storage var/scheduler \
    && sha256sum composer.lock /usr/share/fight/client/package-lock.json > /usr/share/fight/locks.sha256 \
    && dpkg-query -W > /usr/share/fight/os-packages.txt \
    && php -r 'require "vendor/autoload.php"; foreach (["curl", "openssl", "pdo_pgsql", "sodium"] as $extension) { if (!extension_loaded($extension)) exit(1); } new App\Adapter\Security\Password\Argon2idPasswords(); new App\Adapter\Security\Password\LocalCompromisedPasswords("resources/passwords/common.sha256");'

ARG REVISION
ARG VERSION
LABEL org.opencontainers.image.title="Fight Agent OS" \
      org.opencontainers.image.source="https://github.com/johnnickell/fight-agent-os" \
      org.opencontainers.image.revision="$REVISION" \
      org.opencontainers.image.version="$VERSION" \
      org.opencontainers.image.licenses="MIT AND CC-BY-SA-4.0"
USER 33:33
EXPOSE 8443
ENTRYPOINT ["/usr/local/bin/fight-production"]
CMD ["fpm"]
