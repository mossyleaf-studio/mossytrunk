FROM dunglas/frankenphp:1-php8.5.14-trixie AS base

RUN install-php-extensions pdo_pgsql intl zip gd opcache apcu

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    SERVER_NAME=":80"

COPY docker/php/app.ini $PHP_INI_DIR/conf.d/zz-app.ini

WORKDIR /app


FROM base AS vendor

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction


FROM node:26-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json .npmrc ./
COPY --from=vendor /app/vendor/symfony/ux-vue vendor/symfony/ux-vue
COPY --from=vendor /app/vendor/symfony/ux-turbo vendor/symfony/ux-turbo
RUN npm ci --no-audit --no-fund
COPY webpack.config.js tsconfig.json ./
COPY assets assets
RUN npm run build


FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/prod.ini $PHP_INI_DIR/conf.d/zz-prod.ini
COPY docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/php/docker-entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

COPY --from=vendor /app/vendor vendor
COPY . .
COPY --from=assets /app/public/build public/build

RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer dump-env prod \
    && composer run-script --no-dev post-install-cmd \
    && mkdir -p var/cache var/log var/share \
    && chown -R www-data:www-data var

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -fsS http://localhost/health || exit 1

ENTRYPOINT ["app-entrypoint"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]


FROM scratch AS turbofire-source

ADD https://github.com/InjustFr/turbofire.git#5e7a3e9d944fd88878229523f7c9e2e829870cb4:extension /


FROM base AS turbofire-build

COPY --from=turbofire-source / /usr/src/php/ext/turbofire
RUN docker-php-ext-install turbofire


FROM base AS dev

COPY --from=turbofire-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY docker/php/turbofire.ini $PHP_INI_DIR/conf.d/zz-turbofire.ini

# Coverage for make crap, which turns it on (-d pcov.enabled=1): enabled, pcov slows all PHP 2x.
RUN install-php-extensions pcov \
    && echo 'pcov.enabled=0' > "$PHP_INI_DIR/conf.d/zz-pcov.ini"
