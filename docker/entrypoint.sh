#!/bin/sh
#
# Entrypoint of the application image.
#
#   RUN_APP=1        start nginx and php-fpm (the web application)
#   RUN_SCHEDULER=1  start "php artisan schedule:work"
#   RUN_SEED=1       run "php artisan db:seed" after the migrations (only with RUN_APP=1)
#
# A container that runs the web application migrates the database on every start. A container that only
# runs the scheduler never migrates, it waits until the web application container has done it.

set -eu

cd /var/www/html

RUN_APP="${RUN_APP:-1}"
RUN_SCHEDULER="${RUN_SCHEDULER:-1}"
RUN_SEED="${RUN_SEED:-0}"
DB_WAIT_TIMEOUT="${DB_WAIT_TIMEOUT:-90}"
MIGRATION_WAIT_TIMEOUT="${MIGRATION_WAIT_TIMEOUT:-300}"

export RUN_APP RUN_SCHEDULER RUN_SEED

fail() {
    echo "entrypoint: $1" >&2
    exit 1
}

require_flag() {
    case "$2" in
        0 | 1) ;;
        *) fail "$1 must be 0 or 1, got '$2'." ;;
    esac
}

artisan() {
    su-exec www-data php artisan "$@" --no-interaction
}

database_is_reachable() {
    php -d display_errors=0 <<'PHP'
<?php
try {
    new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: 'database', getenv('DB_PORT') ?: '3306', getenv('DB_DATABASE') ?: ''),
        getenv('DB_USERNAME') ?: '',
        getenv('DB_PASSWORD') ?: '',
        [PDO::ATTR_TIMEOUT => 3],
    );
} catch (Throwable $exception) {
    fwrite(STDERR, 'entrypoint: database is not reachable yet: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
PHP
}

wait_for_database() {
    waited=0

    until database_is_reachable; do
        if [ "$waited" -ge "$DB_WAIT_TIMEOUT" ]; then
            fail "the database did not become reachable within ${DB_WAIT_TIMEOUT} seconds."
        fi

        sleep 3
        waited=$((waited + 3))
    done
}

wait_for_migrations() {
    waited=0

    # Exits with a failure while the migrations table is missing or a migration is pending.
    until artisan migrate:status --pending=1 >/dev/null 2>&1; do
        if [ "$waited" -ge "$MIGRATION_WAIT_TIMEOUT" ]; then
            fail "the migrations were not applied within ${MIGRATION_WAIT_TIMEOUT} seconds. Is the web application container running?"
        fi

        echo "entrypoint: waiting for the web application container to run the migrations..."
        sleep 3
        waited=$((waited + 3))
    done
}

require_flag RUN_APP "$RUN_APP"
require_flag RUN_SCHEDULER "$RUN_SCHEDULER"
require_flag RUN_SEED "$RUN_SEED"

if [ "$RUN_APP" = "0" ] && [ "$RUN_SCHEDULER" = "0" ]; then
    fail "RUN_APP and RUN_SCHEDULER are both 0, there is nothing to run."
fi

if [ -z "${APP_KEY:-}" ]; then
    fail "APP_KEY is empty. Set APP_KEY=base64:... and recreate the container."
fi

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

wait_for_database

if [ "$RUN_APP" = "1" ]; then
    # A cached configuration of an earlier start of this container must not hide the current environment.
    artisan config:clear

    artisan migrate --force

    if [ "$RUN_SEED" = "1" ]; then
        if ! php -r 'require "vendor/autoload.php"; exit(class_exists("Faker\\Factory") ? 0 : 1);' 2>/dev/null; then
            fail "RUN_SEED=1 needs the factories' dev dependencies. Build the image with --build-arg COMPOSER_DEV=true."
        fi

        artisan db:seed --force
    fi

    if [ ! -e public/storage ]; then
        artisan storage:link
    fi

    artisan optimize
else
    wait_for_migrations
fi

if [ "$RUN_APP" = "0" ]; then
    exec su-exec www-data php artisan schedule:work --no-interaction
fi

exec supervisord --configuration /etc/supervisord.conf
