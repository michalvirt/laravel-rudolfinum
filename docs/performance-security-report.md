# Performance and security test report

Date: 3 December 2026. Tested code: `main` at `2f7c171` plus the load test files (`tests/Performance/load-test.mjs`, `database/seeders/LoadTestSeeder.php`).

## 1. Summary

100 users used the whole application at the same time. The application stayed **correct and secure** under load: no `5xx`, no lost or duplicated data, and every one of the 1,080 forbidden requests made during the load was refused with `403`. It was **slow**: half of the requests took more than 1.4 s and one in twenty more than 11.9 s, against 42 ms and 326 ms for a single user.

The main cause is SQLite in its default rollback journal mode. Every request writes its session row, so all requests queue behind one database write lock. Switching only the journal mode to WAL made the same test 2.7 times faster (p95 from 11.9 s to 2.9 s). What remains is CPU work on a small pool of PHP workers (PDF and XLSX exports, password hashing) and large responses (the whole translation dictionary and the full month plan are sent again after every change).

The security probes found no critical or high problem. They found four medium problems: no rate limit on expensive exports, no per-IP login limit against password spraying, a production password policy weaker than documented, and no Content-Security-Policy. Section 5 lists them all.

| Metric (100 users, 2 journeys each) | Default SQLite |  SQLite WAL | 1 user (baseline) |
| ----------------------------------- | -------------: | ----------: | ----------------: |
| Duration of the test                |        205.4 s |      74.4 s |                 — |
| HTTP requests                       |          8,972 |       8,950 |               251 |
| Throughput                          |     43.7 req/s | 120.2 req/s |                 — |
| Median (p50)                        |       1,358 ms |      494 ms |             42 ms |
| p90                                 |       4,731 ms |    2,005 ms |            122 ms |
| p95                                 |      11,901 ms |    2,934 ms |            326 ms |
| p99                                 |      24,151 ms |    5,128 ms |            483 ms |
| Slowest request                     |      38,189 ms |    9,909 ms |            549 ms |
| Average complete journey of a user  |        162.7 s |      56.0 s |                 — |
| Server errors (`5xx`, network)      |              0 |           0 |                 0 |
| Data transferred                    |         400 MB |      400 MB |                 — |

## 2. How the test was run

### 2.1 Environment

| Item           | Value                                                                                                                                     |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Machine        | macOS, 8 CPU cores, 16 GB RAM; the load generator and the server on the same machine                                                      |
| Server         | PHP 8.6 built-in server, `PHP_CLI_SERVER_WORKERS=8` (the Docker image runs php-fpm with `pm.max_children = 10`), OPcache on               |
| Laravel        | 13.45, `APP_ENV=local`, `APP_DEBUG=false`, config and routes **not** cached (production runs `artisan optimize`)                          |
| Database       | SQLite file `database/loadtest.sqlite` (a disposable copy, never the development database); `database` session, cache and queue drivers   |
| Disabled parts | Inertia SSR (`INERTIA_SSR_ENABLED=false`), Inertia DevTools recording (`INERTIA_DEVTOOLS_ENABLED=false`), real mail (`MAIL_MAILER=array`) |
| Not tested     | Google Sheets import runs and saving import settings (they call the Google API), the scheduler, nginx (headers, gzip)                     |

### 2.2 Data

`Database\Seeders\LoadTestSeeder` created 100 accounts (5 administrators, 15 planners, 80 viewers, password `password`), the default categories, two events a day for December 2026 and January 2027 (124 events, 248 objects, the first event of each day with a viewer as operator and another as engineer, every fifth day with an accepted change waiting for confirmation), the matching availability days, 20 reports and 60 email log rows.

### 2.3 Load profile

100 virtual users started evenly over 20 seconds. Each one ran its complete journey twice and paused up to 0.8 s between steps. Every user has its own session and XSRF cookie, sends `X-Inertia` requests and follows the redirect after every change, exactly like the browser client.

| Role               | Journey (every iteration)                                                                                                                                                                                                                                                                                                                                                                                     |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Everybody          | Login page, sign in, home, theme toggle (twice), save profile, calendar (two months), plan view (two months), events filter (all, mine), select and clear a "Ready to work" day, confirm accepted changes, sometimes (30 %) clear an assigned day which removes the user from events and notifies 21 planners and administrators, XLSX and PDF export, reports list, create, edit and delete a report, logout |
| Viewers (80)       | Six forbidden requests (accounts, plan editor, email notifications, create an event, edit and delete another user's report), each must return `403`                                                                                                                                                                                                                                                           |
| Planners (15)      | Plan editor, add an event, add two objects, edit and reorder them, assign themselves, hide the original text, show the staff of the month, delete an object and the event, four forbidden administrator pages                                                                                                                                                                                                 |
| Administrators (5) | Categories (list, create, edit, delete), accounts (list, create, edit, reset password, disable, delete), group notification permissions, email notification log (three filters), notification settings, send one notification, import page, reports order, and the whole planner journey                                                                                                                      |

## 3. Results under load (default SQLite)

Sorted by p95. Times include the redirect and the page reload that follow every change. "Size" is the average body of the final response.

| Endpoint                                                | Requests | p50 (ms) | p95 (ms) | Max (ms) | Size (KB) | p95 with WAL (ms) |
| ------------------------------------------------------- | -------: | -------: | -------: | -------: | --------: | ----------------: |
| `GET /plan-calendar-view/export/pdf`                    |      200 |    1,956 |   23,666 |   25,651 |      file |             3,602 |
| `PUT /reports/{id}`                                     |      200 |    2,155 |   21,500 |   34,419 |        33 |             2,545 |
| `PUT /plan-calendar-view/availability` (select)         |      200 |    2,054 |   20,036 |   35,522 |        63 |             3,271 |
| `POST /reports`                                         |      200 |    2,250 |   20,015 |   38,021 |        33 |             3,744 |
| `PUT /plan-calendar-view/availability` (clear)          |      200 |    2,375 |   19,585 |   34,421 |        65 |             3,702 |
| `PUT /plan-calendar-view/availability` (clear + notify) |       49 |    1,998 |   18,850 |   27,727 |        72 |             4,254 |
| `POST /logout`                                          |      200 |    1,686 |   18,264 |   28,818 |        22 |             2,680 |
| `DELETE /reports/{id}`                                  |      200 |    2,036 |   18,198 |   31,854 |        33 |             1,969 |
| `GET /plan-calendar-view/export/xlsx`                   |      200 |    1,209 |   13,330 |   20,698 |      file |             2,252 |
| `GET /reports`                                          |      210 |    1,042 |   11,620 |   21,764 |        32 |             2,215 |
| `GET /plan-calendar-edit`                               |       40 |    1,099 |   10,211 |   13,686 |        98 |               684 |
| `PUT /plan-calendar-view/events-filter`                 |      400 |    1,818 |    7,655 |   38,189 |        79 |             1,997 |
| `POST /plan-events`                                     |       40 |    1,772 |    5,337 |   11,222 |       100 |             1,089 |
| `POST /login`                                           |      200 |    2,153 |    4,171 |   32,021 |        23 |             6,566 |
| `PUT /profile`                                          |      200 |    1,493 |    3,493 |   24,140 |        23 |             2,692 |
| `GET /plan-calendar-view`                               |      400 |      879 |    3,165 |   16,408 |        82 |             1,632 |
| `GET /calendar`                                         |      400 |      807 |    2,206 |   19,044 |        27 |             1,084 |
| `GET /` (home)                                          |      200 |      662 |    2,023 |   19,340 |        23 |             3,271 |
| `GET /login` (HTML)                                     |      200 |      670 |    1,708 |   10,078 |        33 |             3,172 |
| `GET /email-notifications`                              |       30 |      583 |    1,668 |    2,523 |        35 |               548 |

The full table of all 47 measured operations, with every status code, is in `storage/app/load-test/result-100-users.json` (WAL run: `result-100-users-wal.json`, baseline: `result-baseline-1-user.json`).

Single user, no load: every page and change answers in 10–90 ms, except sign in (483 ms), creating an account or resetting a password (330–350 ms, password hashing) and the PDF export (295 ms).

## 4. Performance problems

### P1. SQLite write lock serialises every request (critical)

**Evidence.** With the default journal mode (`journal_mode = delete`, `busy_timeout` not set in `config/database.php`) the median was 32 times the single-user median. Writes were worst (p95 18–21 s for reports and availability), but even pure page views waited, because the `database` session driver writes the session row at the end of every request and the login limiter writes to the `cache` table. Changing only the journal mode to WAL, with the same code, data and workers, raised throughput from 43.7 to 120.2 requests per second and cut p95 from 11.9 s to 2.9 s and p99 from 24.2 s to 5.1 s. There were no "database is locked" errors because PDO waits up to 60 s for the lock by default, so the problem shows up as latency instead of errors.

**Fix.** Make `journal_mode`, `busy_timeout` and `synchronous` configurable and default to `WAL`, `5000` and `NORMAL` for SQLite, or run production on MariaDB as the Docker setup already does. Keep sessions out of the hot write path where possible (Redis or the file driver for sessions and cache, after checking the "sign out other sessions" behaviour, which needs the `database` driver).

### P2. CPU-heavy requests block a small worker pool (high)

**Evidence.** A PDF export costs about 0.3 s of CPU and an XLSX export about 0.07 s; signing in costs about 0.25 s of bcrypt. With 8 workers (the Docker image has 10), 100 users exporting at the same time kept workers busy: the PDF p95 was 23.7 s (3.6 s with WAL) and sign in reached 6.6 s p95 in the WAL run, where the database no longer hid the CPU limit. One viewer can request 15 PDFs in parallel without any limit (see S1).

**Fix.** Cache the generated export per month and plan version (invalidate on any change of the month's events, objects, assignments or staff visibility), rate limit the export routes, and size `pm.max_children` to the CPU cores and memory of the production host.

### P3. Large responses on every request (high)

**Evidence.** 9,000 requests transferred 400 MB, 45 KB on average. Every response carries the whole frontend dictionary (`translations`, about 21 KB, even on the login page, which is 34 KB of HTML). The plan pages are 82 KB (view) and 98 KB (editor), and every change on them (availability, events filter, objects, assignments) reloads the whole month again: 63–105 KB per click.

**Fix.** Send `translations` only once per visit (Inertia v3 once props, or a versioned static JSON file the browser caches). After changes, reload only the props that changed (`only` / partial reloads), and consider deferred props for `staff` and `categories`. Keep gzip in nginx.

### P4. Date filters cannot use their indexes (medium)

**Evidence.** All 15 `whereDate()` calls in `app/` compile to `strftime('%Y-%m-%d', "date") >= ?` on SQLite, so the indexes on `plan_events.date` and `plan_availabilities.date` are not used. With two months of data this costs little, but every year adds about 700 events and the month queries scan the whole table.

**Fix.** Use `whereBetween('date', [$from, $to])` (or `where('date', '>=', …)`) with `Y-m-d` strings on `date` columns, and add a test that the month query keeps working.

### P5. Concurrency side effects (low)

- `PUT /reports/order` failed with a validation error in 4 of the 6 attempts under load, because another user had created or deleted a report since the administrator loaded the page. The request must list every report exactly once. Accept a partial order (reorder only the posted ids) or reload the list and retry in the UI.
- New report positions and new object positions are `max(position) + 1` without a lock, so two simultaneous creations can get the same position (not observed in this run). Selecting a "Ready to work" day checks and then inserts (`PlanAvailabilityService::select`), so a double click can hit the unique index and return `500` (not observed). Use `insertOrIgnore`/`firstOrCreate` with the unique key, and a transaction with a lock for positions.
- `PlanAvailabilityService::deselect` writes one email log row per receiver (21 rows) inside the request; the notification setting "immediate" would also send every mail synchronously inside the request (`EmailNotifier::notify`). Queue the sending.

## 5. Security results

### 5.1 Checks that passed

| Area              | Result                                                                                                                                                                                     |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Authentication    | Guests are redirected from every protected page; a session is useless after logout; a disabled account is signed out on its next request.                                                  |
| Authorization     | A viewer got `403` on 11 administrator and planner endpoints; during the load 960 viewer and 120 planner requests to forbidden endpoints were all refused.                                 |
| Object access     | A viewer cannot edit or delete another user's report, or confirm a change of an event they are not assigned to.                                                                            |
| Mass assignment   | `PUT /profile` with `permission_group_id`, `permissions` and `is_enabled` changed nothing; `POST /reports` ignored `status`, `position`, `admin_notes` and `user_id`.                      |
| Stored XSS        | A report titled `</script><script>…</script><img onerror>` is JSON-escaped in the HTML page and cannot leave the page `<script>` tag. The React UI does not use `dangerouslySetInnerHTML`. |
| CSRF              | A `POST` without the XSRF token returns `419`.                                                                                                                                             |
| Login throttling  | The 6th failed attempt for one email is throttled ("try again in 59 seconds").                                                                                                             |
| Cookies           | The session cookie is `HttpOnly` and `SameSite=Lax`.                                                                                                                                       |
| Malformed input   | SQL-injection-like months, arrays instead of strings, invalid UUIDs, dates in the past, unknown enum values and a path in `month` never returned `5xx`.                                    |
| Information leaks | The 404 page has no stack trace; `/.env`, `/storage/logs/laravel.log` and `/telescope` are not reachable; the plan view sends only id, name and surname of the staff.                      |

### 5.2 Problems

| Id  | Severity | Problem                                                                                                                                                                                                                                                                                                                                                                         | Recommendation                                                                                                                                                        |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S1  | Medium   | Expensive endpoints have no rate limit. One viewer started 15 PDF exports in parallel and none was throttled. With 10 php-fpm workers, a handful of such requests from one account blocks the whole application (denial of service by an authenticated user).                                                                                                                   | Add a named rate limiter (for example 10 exports per minute per user) to both export routes and cache the generated files (P2).                                       |
| S2  | Medium   | Login throttling is keyed by email and IP only. 15 sign-in attempts with 15 different emails from one IP (password spraying) were never throttled.                                                                                                                                                                                                                              | Add a second limiter per IP (for example 20 attempts per minute) in `LoginRequest` or as `throttle` middleware on `POST /login`.                                      |
| S3  | Medium   | The production password policy is weaker than the documentation said: `AppServiceProvider` requires 8 characters with mixed case, letters and numbers; `symbols()` and `uncompromised()` are commented out, while README, the API reference and the create-user flow promised 12+ characters, symbols and a breach check. Outside production `password` is accepted (verified). | Decide on the policy, restore `min(12)` and `uncompromised()` if that is the intent, and keep the documentation in line (now corrected to describe the current code). |
| S4  | Medium   | No `Content-Security-Policy` is sent, neither by Laravel nor by the Docker nginx. The other security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, HSTS) come only from `docker/nginx.conf`, so a deployment without that nginx (for example Laravel Cloud, which the README mentions) sends none.                                                   | Add a small middleware that sets the security headers and a CSP (nonce for the inline color-scheme script and the Vite tags) in Laravel itself.                       |
| S5  | Low      | Sign-in timing reveals whether an account exists: about 420 ms for an existing email with a wrong password against 230 ms for an unknown email, because the password is hashed only for existing accounts.                                                                                                                                                                      | Hash a dummy password for unknown emails or wrap the attempt in `Illuminate\Support\Timebox`.                                                                         |
| S6  | Low      | Development tooling is reachable in the `local` environment: `POST /_boost/browser-logs` accepts unauthenticated requests (`200`) and Inertia DevTools records every request to `storage/inertia-devtools` (109 files) and serves them on `/_inertia/devtools/entries`. Neither exists in the production image (no dev packages, DevTools only in `local`).                     | Never run a shared or staging server with `APP_ENV=local`; set `INERTIA_DEVTOOLS_ENABLED=false` where DevTools are not needed.                                        |
| S7  | Low      | Disabled accounts are still listed as staff in the plan editor and can be assigned to events (`exists:users,id` does not check `is_enabled`).                                                                                                                                                                                                                                   | Filter `is_enabled` in `PlanCalendarBuilder::staff()` for the editor and in `UpdatePlanEventAssignmentsRequest`.                                                      |
| S8  | Low      | Report permissions are checked two ways: editing uses the `reports.manage` permission, deleting another user's report uses the group name `Administrators`. A custom group with `reports.manage` can edit but not delete; renaming the group removes the right silently.                                                                                                        | Use one rule (a `ReportPolicy` based on `reports.manage`).                                                                                                            |
| S9  | Info     | The session cookie is not `Secure` on plain HTTP (expected in this test). Local `.env` has `SESSION_ENCRYPT=false` and `APP_DEBUG=true`.                                                                                                                                                                                                                                        | In production keep an `https://` `APP_URL` or `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `APP_DEBUG=false` (the Docker example does).                   |
| S10 | Info     | Every user with `plan-calendar.view` receives the names of all users and the ids of the users who are ready to work on each day.                                                                                                                                                                                                                                                | Acceptable for an internal tool; review if external users ever get access.                                                                                            |

## 6. Other observations

- `public/hot` points to a Vite dev server (`http://127.0.0.1:5173`) that was not running, so every HTML page referenced dev-server assets. Delete the file when the dev server is stopped, or run `npm run build`.
- `docs/API.md` and `docs/openapi.yaml` were missing the reports endpoints and `PUT /accounts/{account}/status`, listed `/` as public and counted ten permissions; they are corrected together with this report.
- The XLSX and PDF exports have no automated tests (README); the load test now at least checks that they answer `200` under load.

## 7. Recommended order of work

1. P1: WAL and `busy_timeout` for SQLite, or MariaDB in production.
2. S1 and P2: rate limit and cache the exports.
3. S2, S3, S4: per-IP login limit, password policy, security headers with CSP.
4. P3: send translations once and use partial reloads on the plan pages.
5. P4, P5, S5, S7, S8: the smaller fixes.

Rerun the load test after each step (section 2 and README, "Load and security test") and compare with the numbers in section 1. These steps are part of [`docs/refactoring-plan.md`](refactoring-plan.md).
