# syntax=docker/dockerfile:1

# One application image: nginx + php-fpm + the project (+ the scheduler).
#
#   vendor        - Composer dependencies (Debian, build tools, cached until composer.lock changes)
#   node_modules  - npm dependencies (cached until package-lock.json changes)
#   assets        - application source, optimized autoloader, Wayfinder route files and the Vite build
#   runtime       - the final image: PHP-FPM on Alpine, nginx, supervisord and the built application only
#
#   docker build -t rudolfinum-app .
#
# Build arguments:
#   PHP_VERSION    PHP minor version of the build and runtime images.
#   NODE_VERSION   Node major version used to build the assets.
#   VITE_APP_NAME  Application name compiled into the JavaScript bundle (same as APP_NAME).
#   APP_ICON       Material icon compiled into the JavaScript bundle and generated as the favicons
#                  (same as APP_ICON of the container, empty for none).
#   COMPOSER_DEV   "true" also installs the require-dev packages. Only needed for RUN_SEED=1, because the
#                  seeders use the model factories, which need Faker.

ARG PHP_VERSION=8.5
ARG NODE_VERSION=22

FROM node:${NODE_VERSION}-bookworm-slim AS node_bin

FROM composer:2 AS composer_bin

FROM mlocati/php-extension-installer:2 AS php_extension_installer

# ---------------------------------------------------------------------------------------------------------
# vendor: Composer dependencies
# ---------------------------------------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-bookworm AS vendor

ARG COMPOSER_DEV=false

# The application boots in the build stages only to run "package:discover" and "wayfinder:generate".
# The values are dummies and these stages are not part of the final image.
ENV APP_ENV=production \
    APP_DEBUG=0 \
    APP_KEY=base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY= \
    DB_CONNECTION=sqlite \
    DB_DATABASE=:memory: \
    CACHE_STORE=array \
    SESSION_DRIVER=array \
    QUEUE_CONNECTION=sync \
    MAIL_MAILER=array \
    LOG_CHANNEL=stderr \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer_bin /usr/bin/composer /usr/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates git libatomic1 unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions bcmath gd intl pcntl pdo_mysql zip

WORKDIR /app

COPY composer.json composer.lock ./

RUN --mount=type=cache,target=/root/.composer/cache \
    if [ "${COMPOSER_DEV}" = "true" ]; then dev_flag=""; else dev_flag="--no-dev"; fi \
    && composer install ${dev_flag} --no-progress --no-scripts --no-autoloader --prefer-dist

# ---------------------------------------------------------------------------------------------------------
# node_modules: npm dependencies
# ---------------------------------------------------------------------------------------------------------
FROM node_bin AS node_modules

WORKDIR /app

COPY package.json package-lock.json ./

RUN --mount=type=cache,target=/root/.npm \
    npm ci

# ---------------------------------------------------------------------------------------------------------
# assets: source, autoloader, Wayfinder route files and the Vite build
# ---------------------------------------------------------------------------------------------------------
FROM vendor AS assets

ARG COMPOSER_DEV=false
ARG VITE_APP_NAME=Laravel
ARG APP_ICON=

ENV VITE_APP_NAME=${VITE_APP_NAME} \
    APP_ICON=${APP_ICON}

# Debian build stage: the Vite toolchain ships glibc binaries. Node is copied from the official image.
COPY --from=node_bin /usr/local/bin/node /usr/local/bin/node
COPY --from=node_bin /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY . .

RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && if [ "${COMPOSER_DEV}" = "true" ]; then dev_flag=""; else dev_flag="--no-dev"; fi \
    && composer dump-autoload ${dev_flag} --optimize --classmap-authoritative

COPY --from=node_modules /app/node_modules ./node_modules

# Wayfinder runs "php artisan wayfinder:generate" during the build, so PHP and vendor must be present here.
RUN npm run build

# ---------------------------------------------------------------------------------------------------------
# runtime: the final image
# ---------------------------------------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS runtime

COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/

RUN apk add --no-cache nginx supervisor su-exec \
    && install-php-extensions bcmath gd intl opcache pcntl pdo_mysql zip \
    && rm -rf /tmp/* /var/cache/apk/* /usr/local/bin/install-php-extensions \
    && mkdir -p /run/nginx

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/www.conf /usr/local/etc/php-fpm.d/zzz-app.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/exit-on-process-stop.sh /usr/local/bin/exit-on-process-stop
COPY docker/healthcheck.sh /usr/local/bin/healthcheck
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

RUN chmod +x /usr/local/bin/exit-on-process-stop /usr/local/bin/healthcheck /usr/local/bin/entrypoint

WORKDIR /var/www/html

COPY --from=assets --chown=www-data:www-data /app/artisan /app/composer.json ./
COPY --from=assets --chown=www-data:www-data /app/app ./app
COPY --from=assets --chown=www-data:www-data /app/bootstrap ./bootstrap
COPY --from=assets --chown=www-data:www-data /app/config ./config
COPY --from=assets --chown=www-data:www-data /app/database ./database
COPY --from=assets --chown=www-data:www-data /app/lang ./lang
COPY --from=assets --chown=www-data:www-data /app/public ./public
COPY --from=assets --chown=www-data:www-data /app/resources/views ./resources/views
COPY --from=assets --chown=www-data:www-data /app/routes ./routes
COPY --from=assets --chown=www-data:www-data /app/vendor ./vendor

RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

ENV APP_ENV=production \
    RUN_APP=1 \
    RUN_SCHEDULER=1 \
    RUN_SEED=0

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 CMD ["healthcheck"]

ENTRYPOINT ["entrypoint"]
