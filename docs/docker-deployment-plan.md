# Docker deployment plan

Goal: run the project on a Docker server with two containers.

- `database` - MariaDB, separate container, persistent volume.
- `app` - one image with nginx, php-fpm, the project and (optionally) the scheduler.

On every start of the `app` container the database migrations run first, then the application starts.

## 1. Problems with the current setup

- `Dockerfile` and `compose.production.yaml` split the app into 6 containers (`app`, `web`, `ssr`, `migrate`, `scheduler`, `queue`). The target is one app container with nginx plus a separate MariaDB container.
- The `ssr` stage builds `bootstrap/ssr`, but `resources/js` has no SSR entry. The stage cannot work.
- `.env.production.example` still uses `DB_CONNECTION=pgsql` (port 5432) while the compose file uses MariaDB.
- `docker/nginx/default.conf` uses `fastcgi_pass app:9000`, which only works when nginx and php-fpm are in separate containers.
- The PHP image misses `gd` and `zip`, which `barryvdh/laravel-dompdf` and `phpoffice/phpspreadsheet` (PDF and XLSX export) need.

## 2. Decisions

| Topic           | Decision                                                                                                                                                                                                         |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Containers      | `database` (MariaDB) and `app` (nginx + php-fpm + project).                                                                                                                                                      |
| Process manager | `supervisord` inside `app`.                                                                                                                                                                                      |
| Scheduler       | In the same container by default. Can be switched off or run alone from the same image (section 5).                                                                                                              |
| Queue worker    | None. The app dispatches no queued jobs and mail is sent synchronously.                                                                                                                                          |
| Migrations      | `php artisan migrate --force` on every start of an `app` container that runs the web application.                                                                                                                |
| Default data    | Permission groups and the first administrator account are created by data migrations (section 7), so they exist after the first start without seeding.                                                           |
| Seeding         | Only for demo data. Off by default. `RUN_SEED=1` runs `php artisan db:seed --force` after migrations.                                                                                                            |
| TLS             | Terminated by Nginx Proxy Manager (Let's Encrypt) in front of the container. The container serves plain HTTP on port `8080`. Access through the proxy is allowed with the `TRUSTED_PROXIES` option (section 9a). |
| Image delivery  | Built on the Docker server (`docker compose up -d --build`). No registry, no CI workflow.                                                                                                                        |
| Files and port  | `compose.yaml`, `HTTP_PORT` defaults to `8080`.                                                                                                                                                                  |
| Data            | MariaDB starts empty. No SQLite import.                                                                                                                                                                          |

## 3. Files

### Delete

- `Dockerfile`
- `compose.production.yaml`
- `docker/` (`php/php.ini`, `php/www.conf`, `php/entrypoint.sh`, `nginx/default.conf`)
- `.env.production.example`

### Create or rewrite

| File                                                                   | Purpose                                                                                                                                                                                                                     |
| ---------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Dockerfile`                                                           | Multi-stage build, one runtime image.                                                                                                                                                                                       |
| `docker/entrypoint.sh`                                                 | Startup logic: checks, wait for DB, migrations, optional seed, optimize, start processes.                                                                                                                                   |
| `docker/supervisord.conf`                                              | Runs nginx, php-fpm and the scheduler. Which ones start is driven by the flags.                                                                                                                                             |
| `docker/exit-on-process-stop.sh`                                       | Supervisord event listener: stops supervisord (and so the container) when any process stops.                                                                                                                                |
| `docker/healthcheck.sh`                                                | Container healthcheck: `/up` when the web application runs, the scheduler process when the scheduler runs.                                                                                                                  |
| `docker/nginx.conf`                                                    | nginx server config, `fastcgi_pass` to local php-fpm.                                                                                                                                                                       |
| `docker/php.ini`                                                       | Production PHP settings (opcache, upload limits, timezone).                                                                                                                                                                 |
| `docker/www.conf`                                                      | php-fpm pool tuning.                                                                                                                                                                                                        |
| `compose.yaml`                                                         | Default all-in-one stack: `database` + `app`.                                                                                                                                                                               |
| `compose.split.yaml`                                                   | Override: `app` without scheduler plus a separate `scheduler` service.                                                                                                                                                      |
| `.env.production.example`                                              | Environment template for MariaDB.                                                                                                                                                                                           |
| `.dockerignore`                                                        | Rewritten for the new build.                                                                                                                                                                                                |
| `README.md`                                                            | Short "Docker deployment" section.                                                                                                                                                                                          |
| `database/migrations/<timestamp>_create_default_permission_groups.php` | Data migration: creates the `Administrators`, `Planners` and `Viewers` groups (section 7).                                                                                                                                  |
| `database/migrations/<timestamp>_create_first_administrator.php`       | Data migration: creates the first user in the `Administrators` group from env (section 7).                                                                                                                                  |
| `config/initial-admin.php`                                             | Reads optional `INITIAL_ADMIN_*` (with the temporary administrator defaults) and `SEED_DEFAULT_DATA` from env, so migrations use `config()` and not `env()`.                                                                |
| `phpunit.xml`, `phpunit.browser.xml` (modify)                          | Set `SEED_DEFAULT_DATA=false` so the test database stays empty (section 7).                                                                                                                                                 |
| `tests/Feature/...MigrationTest.php`                                   | Tests for the two new migrations.                                                                                                                                                                                           |
| `bootstrap/app.php` (modify)                                           | Add `$middleware->trustProxies(at: env('TRUSTED_PROXIES'))`. Laravel 13 has no built-in `TRUSTED_PROXIES` env support, so without this the app would see `http` and the proxy IP instead of `https` and the real client IP. |

## 4. Dockerfile

Multi-stage build.

1. **`vendor`** - `php:8.5-cli-bookworm` with the required extensions (`bcmath`, `gd`, `intl`, `pcntl`, `pdo_mysql`, `zip`) and Composer. `composer install --no-dev --no-scripts --no-autoloader`, cached until `composer.lock` changes.
2. **`node_modules`** - Node 22, `npm ci`, cached until `package-lock.json` changes.
3. **`assets`** - based on `vendor`, with Node copied in.
    - Copies the source, runs `composer dump-autoload --optimize --classmap-authoritative` (which runs `package:discover`), copies `node_modules` and runs `npm run build`.
    - Wayfinder generates TypeScript route files during the build, so PHP and `vendor` must be available in this stage.
    - Only for the build stages: dummy `APP_KEY`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`. They never reach the runtime image.
4. **`runtime`** - `php:8.5-fpm-alpine`.
    - Packages: `nginx`, `supervisor`, `su-exec`. PHP extensions: `bcmath`, `gd`, `intl`, `opcache`, `pcntl`, `pdo_mysql`, `zip`.
    - Copies only the built application from `assets`: `app`, `bootstrap`, `config`, `database`, `lang`, `public` (including `public/build`), `resources/views`, `routes`, `vendor`. No tests, no `node_modules`, no sources of the frontend.
    - Creates `storage/*` and `bootstrap/cache` with correct ownership (`www-data`).
    - `EXPOSE 8080`, `ENTRYPOINT ["entrypoint"]`, `HEALTHCHECK`.

- Build arguments: `PHP_VERSION`, `NODE_VERSION`, `VITE_APP_NAME`, and `COMPOSER_DEV` (`true` also installs the require-dev packages, needed only for `RUN_SEED=1` because the seeders use the Faker based factories; the entrypoint stops with a clear message when `RUN_SEED=1` is used without it).

## 5. Roles: web application and scheduler

Two flags control what the container runs. Both default to `1`.

| Flag            | Meaning                                    |
| --------------- | ------------------------------------------ |
| `RUN_APP`       | Start nginx and php-fpm (web application). |
| `RUN_SCHEDULER` | Start `php artisan schedule:work`.         |

| Mode                 | Settings                       | Result                                           |
| -------------------- | ------------------------------ | ------------------------------------------------ |
| All-in-one (default) | `RUN_APP=1`, `RUN_SCHEDULER=1` | nginx, php-fpm and scheduler in one container.   |
| Web only             | `RUN_SCHEDULER=0`              | nginx and php-fpm only.                          |
| Scheduler only       | `RUN_APP=0`                    | Scheduler only, no nginx, no port.               |
| Both off             | `RUN_APP=0`, `RUN_SCHEDULER=0` | Container fails at startup with a clear message. |

The scheduler is required: `routes/console.php` schedules `google-sheet:import` and `email-notifications:send` every minute.

### Alternative: two containers from one image

`compose.split.yaml` is used as an override:

```bash
docker compose -f compose.yaml -f compose.split.yaml up -d --build
```

- `app` gets `RUN_SCHEDULER=0`.
- New `scheduler` service uses the same image with `RUN_APP=0`, no ports, and depends on `database` and `app` (healthy).

To stop one part without editing compose files, set the flag in `.env.production` and recreate the container.

## 6. Entrypoint logic (`docker/entrypoint.sh`)

1. Validate `APP_KEY` is set and that at least one of `RUN_APP` / `RUN_SCHEDULER` is `1`.
2. Wait for MariaDB (connection check with retries and a timeout). Fail with a clear message on timeout.
3. If `RUN_APP=1`:
    - `php artisan config:clear`, so a config cache from a previous start cannot hide changed env values (`optimize:clear` is not used, it also clears the cache store, which is the database and may not be migrated yet).
    - `php artisan migrate --force --no-interaction`. If it fails, the container exits.
    - If `RUN_SEED=1`: `php artisan db:seed --force --no-interaction`.
    - `php artisan storage:link` (if the link does not exist).
    - `php artisan optimize` (config, route, view and event cache).
4. If `RUN_APP=0` (scheduler only):
    - Do not migrate and do not seed. Two containers migrating at once is a race.
    - Wait until there are no pending migrations (with a timeout), then continue.
5. Start processes:
    - Scheduler only: `exec php artisan schedule:work` (SIGTERM handled directly).
    - Otherwise: `exec supervisord -c /etc/supervisord.conf` with nginx, php-fpm and, if enabled, the scheduler.

Supervisord:

- One program per process (`nginx`, `php-fpm`, `scheduler`), `autostart` driven by the flags.
- If any program dies, supervisord exits, so Docker restarts the container (`restart: unless-stopped`).
- All logs go to stdout/stderr.

## 7. Default data: permission groups and first administrator (data migrations)

The permission groups and the first administrator are created by migrations, not by seeders. A migration runs once per database, on the first start of a new installation, and is recorded in the `migrations` table.

### Migration 1: default permission groups

- Creates `Administrators` (all permissions), `Planners` and `Viewers`, with the same permissions as `PermissionGroupFactory` (`administrators()`, `planners()`, `viewers()`), through the `DB` facade (no models in migrations, like the existing `add_plan_availability_removed_permission_to_groups` migration).
- Only runs on a new installation: when any permission group exists already, nothing is created, so an upgrade never brings back a group that was deleted or changes customized groups.
- Timestamp after all current migrations, so on a fresh database it creates the groups with the current permission set (including `planAvailabilityRemoved.notification`). On an existing database the older "add permission" migration has already run.
- `down()` removes the three groups by name.

### Migration 2: temporary administrator

- Creates one temporary user in the `Administrators` group with `email_verified_at` set, a UUID id, a hashed password and default `permissions` (`[]`).
- The account is meant to be deleted in the application as soon as a real administrator has been created.
- Values come from `config/initial-admin.php`, which reads optional environment variables and falls back to these defaults:

    | Env variable             | Default                              |
    | ------------------------ | ------------------------------------ |
    | `INITIAL_ADMIN_EMAIL`    | `temporary@administrator.local`      |
    | `INITIAL_ADMIN_PASSWORD` | `password` (hashed by the migration) |
    | `INITIAL_ADMIN_NAME`     | `Temporary`                          |
    | `INITIAL_ADMIN_SURNAME`  | `Administrator`                      |
    | `INITIAL_ADMIN_PHONE`    | `+420123456789`                      |

- Every value except the password has a default. Outside production the password defaults to `password`. In production the migration throws unless `INITIAL_ADMIN_PASSWORD` has at least 12 characters, so an account with a publicly known password is never created there.
- Only runs on a new installation: skipped when any user exists, so an upgrade of an existing installation never adds an account with a known password. Also skipped when the `Administrators` group does not exist.
- Security note: until the temporary user is deleted (or its password changed in the profile), anyone who knows its password can log in as an administrator. Set a strong `INITIAL_ADMIN_PASSWORD` in `.env.production` before the first start, create the real administrator right after it and delete the temporary account.
- `down()` removes the user with the configured email, if any.

### Tests keep working

Feature tests use `RefreshDatabase` and the `permission_groups.name` column is unique. Data created by migrations would collide with `PermissionGroup::factory()->administrators()` and similar calls in many tests.

- `config/initial-admin.php` has `seed_default_data` from `SEED_DEFAULT_DATA` (default `true`).
- `phpunit.xml` and `phpunit.browser.xml` set `SEED_DEFAULT_DATA=false`, and both migrations do nothing when it is false. The test database stays empty as it is now.
- The new migration tests set the config to `true`, run the migrations and check: groups created with the right permissions, existing group untouched, the temporary administrator created with the default email, a hashed password (not stored as `password`) and the Administrators group, env overrides respected, a second run adds nothing.

### Seeders (optional demo data)

- `RUN_SEED=0` by default. Only migrations run on every start.
- `RUN_SEED=1` runs `db:seed --force` after migrations, only when `RUN_APP=1`.
- `PermissionGroupSeeder` stays and is idempotent (`firstOrCreate`), so it does not conflict with migration 1.
- Caution: `DatabaseSeeder` also creates 8 demo users and the default plan event categories (`PlanEventCategorySeeder`). Do not enable `RUN_SEED` in production unless you want that data.
- The default plan event categories (Koncert, Zkouška, Instalace) are deliberately not created by migrations. They are created only by `PlanEventCategorySeeder` (through `RUN_SEED=1`) or by hand in the application.

## 8. Compose

### `compose.yaml` (default, all-in-one)

- **`database`**
    - `mariadb:11.8`, named volume for `/var/lib/mysql`.
    - `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD`, `MARIADB_ROOT_PASSWORD` from `.env.production`.
    - utf8mb4 / `utf8mb4_unicode_ci`.
    - Healthcheck with `healthcheck.sh --connect --innodb_initialized`.
    - `restart: unless-stopped`, log rotation.
- **`app`**
    - `build: .`, explicit `environment:` list filled from `.env.production` (passed with `--env-file .env.production`, because the project `.env` is the local development file), `DB_CONNECTION=mariadb`, `DB_HOST=database`.
    - `depends_on: database (service_healthy)`.
    - Port `${HTTP_PORT:-8080}:8080`.
    - Volume for `storage/` (uploads, logs, cache) so it persists.
    - `init: true`, `restart: unless-stopped`, log rotation.

### `compose.split.yaml` (override)

See section 5.

## 9. Environment (`.env.production.example`)

- `APP_NAME`, `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=0`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`.
- `HTTP_PORT=8080`, `TRUSTED_PROXIES` (see section 9a).
- `RUN_APP`, `RUN_SCHEDULER`, `RUN_SEED`.
- Optional, commented out with their defaults: `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_PASSWORD`, `INITIAL_ADMIN_NAME`, `INITIAL_ADMIN_SURNAME`, `INITIAL_ADMIN_PHONE` (section 7).
- `DB_CONNECTION=mariadb`, `DB_HOST=database`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`.
- `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `LOG_CHANNEL=stderr`, `LOG_LEVEL=info`.
- `MAIL_*`.
- `GOOGLE_SHEETS_API_KEY`, `GOOGLE_SHEETS_SPREADSHEET_ID`.
- No SSR variables (the app has no SSR).

## 9a. Reverse proxy (Nginx Proxy Manager) and `TRUSTED_PROXIES`

- NPM terminates TLS with Let's Encrypt and forwards to the `app` container on port `8080` (host port `${HTTP_PORT:-8080}` mapped to container port 8080).
- NPM sends `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host`. Laravel only honors them for trusted proxies.
- `TRUSTED_PROXIES` is a container environment variable. It is read from the real process environment in `bootstrap/app.php`, and no `.env` file exists inside the image (`.dockerignore` excludes it). It can be set any way the container gets its environment:
    - `compose.yaml`: `environment: TRUSTED_PROXIES: ${TRUSTED_PROXIES:-}`, which takes the value from the shell or from `.env.production` and is empty when unset.
    - Directly in `compose.yaml` (`TRUSTED_PROXIES: "*"`), in a Portainer stack, or with `docker run -e TRUSTED_PROXIES=...`.
    - Changing it needs a container recreate (`docker compose up -d`), not only a restart.
- Accepted values:
    - empty or unset: no proxy is trusted (default, safe for direct access).
    - `*`: trust the calling IP. Use this when NPM runs in a different Docker network or its IP changes. Port `8080` must then not be reachable from the internet except through NPM (firewall, or bind to the NPM host/network).
    - comma-separated IPs or CIDR (for example `172.18.0.0/16,192.168.1.10`): trust only these proxies. Preferred when the NPM IP or network is stable.
- Set `APP_URL=https://<your-domain>`. With the trusted proxy, generated links, redirects and the secure session cookie use `https`.
- NPM proxy host settings:
    - Scheme `http`, forward host/IP of the Docker server, port `8080`.
    - Enable "Block Common Exploits" and "Force SSL" / HTTP/2 as needed.
    - Websockets are not required.
    - Under "Advanced" add `client_max_body_size 16m;` to match the container nginx, because the NPM default (1 MB) would block larger uploads.
- Optional: if NPM runs in the same Docker network, `compose.yaml` can join an external network and publish no host port. This is not in the default setup.

## 10. Implementation steps

1. Delete old files (section 3).
2. Write `Dockerfile` and `.dockerignore`.
3. Write `docker/` files (`entrypoint.sh`, `supervisord.conf`, `nginx.conf`, `php.ini`, `www.conf`).
4. Write `compose.yaml` and `compose.split.yaml`.
5. Write `.env.production.example`.
6. Add `trustProxies` to `bootstrap/app.php`, with a feature test that a request from a trusted proxy with `X-Forwarded-Proto: https` generates `https` URLs and that without `TRUSTED_PROXIES` the header is ignored.
7. Add `config/initial-admin.php`, the two data migrations and their tests, and set `SEED_DEFAULT_DATA=false` in `phpunit.xml` and `phpunit.browser.xml`. Run the affected tests and the existing migration and seeder tests.
8. Add the "Docker deployment" section to `README.md`.
9. Build and run (section 11).

## 11. Verification

Requires Docker on the development machine.

- `docker compose build` succeeds (Composer, Vite and Wayfinder build).
- `docker compose up -d`: `database` becomes healthy, then `app`.
- Migrations run on every start (check logs after `docker compose restart app`).
- First start on an empty database creates the three permission groups and the temporary administrator, who can log in with `temporary@administrator.local` and the `INITIAL_ADMIN_PASSWORD` they set. A second start does not change or duplicate them.
- A new administrator can be created in the application and the temporary one deleted.
- `RUN_SEED=1` seeds demo data once and a second start does not duplicate it.
- `GET /up` returns 200 and the login page loads with its assets.
- Scheduler runs (logs of `schedule:work`).
- PDF and XLSX export work (confirms `gd` and `zip`).
- Behind NPM with `TRUSTED_PROXIES` set: the site loads over `https`, links and redirects use `https`, and the login session cookie works.
- Split mode: `compose.split.yaml` starts `app` without scheduler and a separate `scheduler` container.
- `RUN_APP=0` and `RUN_SCHEDULER=0` together fail with a clear message.

## 12. Open points

- None. The first administrator is a temporary account (`Temporary Administrator`, `temporary@administrator.local`, password `password`, `+420123456789`). It is deleted in the application after a real administrator has been created.
- None for `TRUSTED_PROXIES`: it is set only through the environment variable. `.env.production.example` ships it empty (no proxy trusted) with commented examples (`*` and a CIDR list), and `compose.yaml` passes it through to the `app` container.
