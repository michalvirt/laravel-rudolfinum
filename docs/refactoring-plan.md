# Refactoring plan

Status: **awaiting approval**. No application code changes until this plan (or a part of it) is approved. Each phase is a separate pull request series and can be approved on its own.

Inputs: a review of the code at `2f7c171`, and the load and security test of 3 December 2026 ([`performance-security-report.md`](performance-security-report.md), problem ids `P1`–`P5` and `S1`–`S10` below refer to it).

## 1. Goals

1. **Fast under load.** 100 concurrent users with p95 below 1 s and p99 below 2 s for pages and changes (today 11.9 s and 24.2 s), exports below 3 s p95, no `5xx`.
2. **Secure by default.** Every medium and low problem of the security report fixed, with a test for each.
3. **Easier to change.** No class or page that mixes querying, business rules and presentation; the large services and React pages split into parts that can be tested on their own.
4. **Documentation that stays true.** README, `docs/API.md`, `docs/openapi.yaml` and the flow documents describe the code, and a test fails when a route is missing from the specification.

## 2. Rules for the work

- Behaviour visible to users does not change unless a step says so. Every step keeps the existing Pest feature and browser tests green and adds tests for what it changes.
- Follow the conventions of the project: Form Requests for validation, thin controllers, services in `app/Services`, Wayfinder for URLs, MUI components, Pest. New base folders (for example `app/Policies`, `app/Http/Resources`, `app/Jobs`) are created with `php artisan make:*` and are listed here for approval.
- No new Composer or npm dependency without separate approval. Nothing in this plan needs one.
- Every pull request runs `composer ci:check`; performance steps also rerun the load test and record the numbers in the pull request.

## 3. Current state in short

| Area          | Observation                                                                                                                                                                                                                                             |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Database      | SQLite with `journal_mode`, `busy_timeout` and `synchronous` left at their defaults (`config/database.php`); `database` driver for sessions, cache and queue. Every request writes. Main cause of the slowness (P1).                                    |
| Queries       | 15 `whereDate()` calls that cannot use the date indexes (P4). The month payload runs the event query twice when the "My events" filter falls back.                                                                                                      |
| Presentation  | Controllers and `PlanCalendarBuilder` build large prop arrays by hand (`AccountController`, `EmailNotificationController`, `PlanImportController`, `ReportController`); the same category and event shapes are written in several places.               |
| Services      | `GoogleSheetImporter` (430 lines) does HTTP, parsing, diffing, accepting and notifying. `EmailNotifier` creates log rows and sends mail synchronously. `PlanCalendarBuilder` (259 lines) builds the view, the editor, the calendar and the staff lists. |
| Authorization | Gates per permission (good), but object rules live in controllers (`abort_unless`, 7 places) and the report rules use both a permission and a group name (S8). No policies.                                                                             |
| Rate limiting | Only the login form, per email and IP (S1, S2).                                                                                                                                                                                                         |
| Shared props  | The whole translation dictionary (21 KB) on every response; plan pages reload the whole month (80–105 KB) after every change (P3).                                                                                                                      |
| Frontend      | Four pages above 700 lines (`email-notifications` 819, `plan-import` 810, `accounts` 756, `plan-calendar-edit` 718) with dialogs, tables and forms in one file.                                                                                         |
| Tests         | Good feature coverage; no tests for the XLSX and PDF exports; no test that the API specification matches the routes.                                                                                                                                    |
| Documentation | Was missing the reports and account status endpoints, called `/` public and described a password policy the code does not enforce. Corrected together with this plan (section 9).                                                                       |

## 4. Phase 0: safety net (S, before any refactor)

| Step | Change                                                                                                                                                                                       | Acceptance                                                      |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| 0.1  | Feature tests for `GET /plan-calendar-view/export/xlsx` and `/pdf`: status, `Content-Disposition` file name, permission, invalid month, and for XLSX the rows read back with PhpSpreadsheet. | Both exports covered; the suite fails if an export breaks.      |
| 0.2  | Record the load test baseline in CI artefacts or the pull request (already in `storage/app/load-test/` locally).                                                                             | Baseline numbers available for comparison in every later phase. |
| 0.3  | A Pest test that compares `Route::getRoutes()` (application routes, without vendor routes) with the paths and methods of `docs/openapi.yaml`.                                                | Adding a route without documenting it fails the suite.          |

## 5. Phase 1: performance (P1–P5)

| Step | Change                                                                                                                                                                                                                                                       | Files                                                                                                               | Acceptance                                                                                                   |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| 1.1  | SQLite connection options from the environment with safe defaults: `DB_JOURNAL_MODE=wal`, `DB_BUSY_TIMEOUT=5000`, `DB_SYNCHRONOUS=normal`. Document in `.env.example`. Production stays on MariaDB (Docker).                                                 | `config/database.php`, `.env.example`, README                                                                       | Load test p95 below 3 s with SQLite (measured 2.9 s with WAL alone).                                         |
| 1.2  | Replace `whereDate()` on `date` columns with range conditions on `Y-m-d` strings. Add local scopes `PlanEvent::scopeBetweenDates()` and `PlanAvailability::scopeBetweenDates()` so the 15 copies of the range code become one.                               | `app/Models/PlanEvent.php`, `PlanAvailability.php`, `PlanCalendarBuilder`, `PlanAvailabilityService`, Form Requests | Same results in all existing tests; `EXPLAIN QUERY PLAN` uses the date index.                                |
| 1.3  | One query for the month: load the events once and filter "My events" in memory, reuse it for `myEventNames`; build `staff` only for the editor and the view, not twice.                                                                                      | `app/Services/PlanCalendarBuilder.php`                                                                              | Query count of `GET /plan-calendar-view` asserted in a test (fewer than today).                              |
| 1.4  | Cache the export table per month and a plan version (a counter or `max(updated_at)` over the month's events, objects, assignments and the month setting); the XLSX and PDF are built from the cached table.                                                  | `PlanCalendarExportTable`, exporters                                                                                | Second export of an unchanged month does not rebuild the table; a change of the month invalidates it (test). |
| 1.5  | Send translations once: share them as an Inertia once prop (or serve `lang/{locale}.json` as a versioned, cacheable asset and load it in `use-translation`).                                                                                                 | `HandleInertiaRequests`, `resources/js/hooks/use-translation.ts`                                                    | Inertia responses after the first visit no longer contain `translations`; the locale switch still works.     |
| 1.6  | Partial reloads on the plan pages: after availability, filter, object, assignment and visibility changes reload only `days` (and `staffVisible`); defer `staff` and `categories` with a skeleton.                                                            | `plan-calendar-view.tsx`, `plan-calendar-edit.tsx`, components                                                      | Response after a change on a plan page below 40 KB (today 63–105 KB); browser tests green.                   |
| 1.7  | Queue the sending of email notifications (a queued job per log row). Add a `queue:work` program to `docker/supervisord.conf` and document it; `composer dev` already runs `queue:listen`.                                                                    | `app/Jobs/SendEmailNotification.php` (new folder), `EmailNotifier`, `docker/supervisord.conf`                       | "Immediate" notifications no longer send inside the request; existing notification tests adapted.            |
| 1.8  | Concurrency fixes (P5): `PlanAvailabilityService::select()` with `insertOrIgnore` on the unique key; positions of reports and objects computed in a transaction with a lock; `PUT /reports/order` accepts the posted subset and keeps the others after them. | `PlanAvailabilityService`, `ReportController`, `PlanEventObjectController`, `ReorderReportsRequest`                 | Tests for a repeated select, simultaneous creation and reordering after another user added a report.         |

## 6. Phase 2: security (S1–S8)

| Step | Change                                                                                                                                                                                                                                                                                                                           | Acceptance                                                                                                                                   |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1  | Named rate limiters in `AppServiceProvider`: `exports` (per user, for example 10 per minute) on both export routes; `login` per IP (for example 20 per minute) in addition to the existing per-email limit.                                                                                                                      | Tests: the 11th export in a minute gets `429`; 21 sign-ins with different emails from one IP are throttled.                                  |
| 2.2  | Decide the production password policy with the product owner; proposed `Password::min(12)->mixedCase()->letters()->numbers()->uncompromised()`. Update docs in the same pull request.                                                                                                                                            | Test with `app()['env'] = 'production'` that a weak password is rejected.                                                                    |
| 2.3  | `SecurityHeaders` middleware: `Content-Security-Policy` with a per-request nonce (Vite `useCspNonce`, the inline colour-scheme script), `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`/`frame-ancestors`, HSTS when HTTPS. Keep nginx headers as defence in depth.                                               | Feature test for the headers; browser tests run without CSP violations.                                                                      |
| 2.4  | Constant-time sign-in: wrap `LoginRequest::authenticate()` in `Illuminate\Support\Timebox`.                                                                                                                                                                                                                                      | Load test check "login timing" passes.                                                                                                       |
| 2.5  | Policies for object rules: `ReportPolicy` (update and delete based on `reports.manage` or authorship, replacing the group-name check), `PlanEventPolicy` (delete only manual events, acknowledge only when assigned), `UserPolicy` (no self-delete or self-disable, delete only disabled). Controllers call `Gate::authorize()`. | Existing authorization tests pass unchanged; a group with `reports.manage` other than Administrators can delete reports (documented change). |
| 2.6  | Exclude disabled accounts from the staff list of the editor and reject them in `UpdatePlanEventAssignmentsRequest`.                                                                                                                                                                                                              | Test: assigning a disabled user returns a validation error.                                                                                  |
| 2.7  | Production checklist in README: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE`/`https` `APP_URL`, `SESSION_ENCRYPT=true`, no `public/hot`, DevTools off.                                                                                                                                                       | README section reviewed.                                                                                                                     |

## 7. Phase 3: backend structure

| Step | Change                                                                                                                                                                                                                                                                                                                                        | Acceptance                                                                               |
| ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| 3.1  | Eloquent API Resources for the shapes sent to pages: `PlanEventResource`, `PlanEventObjectResource`, `PlanEventCategoryResource`, `AccountResource`, `ReportResource`, `EmailNotificationLogResource`, `EmailNotificationActionSettingResource`, `GoogleSheetImportSettingResource`. Controllers pass resources instead of hand-built arrays. | Page props unchanged (asserted by the existing Inertia tests); no duplicated shape left. |
| 3.2  | Split `PlanCalendarBuilder`: a `PlanMonth` value object (requested month, today, grid range, navigation) used by `CalendarController`, both plan controllers and the exports, a query class for the month's events and availabilities, and the resources from 3.1 for the output.                                                             | `PlanCalendarBuilder` below 120 lines or removed; month parsing exists once.             |
| 3.3  | Split `GoogleSheetImporter`: `GoogleSheetsClient` (HTTP, retries, timeouts), `SheetRowParser` (pure PHP, unit tests for dates `d.m.`/`d.m.Y`, year rollover, invalid rows), `GoogleSheetSynchronizer` (create, diff, accept, plan event sync). Notifications through the notifier as today.                                                   | Unit tests for the parser; existing import feature tests unchanged.                      |
| 3.4  | Split `EmailNotifier` into creating log rows (receivers, templates) and sending (job from 1.7); the batch logic of `email-notifications:send` stays.                                                                                                                                                                                          | Existing notification tests pass.                                                        |
| 3.5  | Replace group-name decisions with permissions where they express a capability: the default "My events / All events" filter (`User::defaultPlanCalendarEventsFilter`) becomes "users with `plan-calendar.edit` see all events by default".                                                                                                     | Test per group; documented in `docs/API.md`.                                             |
| 3.6  | Larastan stays at level 7 with no new baseline entries; consider level 8 for `app/Services` after the split.                                                                                                                                                                                                                                  | `composer types:check` green.                                                            |

## 8. Phase 4: frontend structure

| Step | Change                                                                                                                                                                                                                          | Acceptance                                                                 |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| 4.1  | Split the four large pages into feature components in `resources/js/components` (naming like the existing `plan-*.tsx`): table or card list, create/edit dialog, filters, settings panel. Pages keep layout and data flow only. | No page above 350 lines; browser tests green; `npm run types:check` green. |
| 4.2  | Page prop types in `resources/js/types` for every page (matching the resources of 3.1), used by `usePage` and the page components.                                                                                              | No `any` in page props.                                                    |
| 4.3  | Reuse one form dialog pattern (`responsive-dialog`, `useForm`/`<Form>` of Inertia v3) for accounts, categories, reports, imports and notification settings.                                                                     | Duplicate dialog code removed.                                             |
| 4.4  | Skeletons for deferred props (1.6) and optimistic updates for the "Ready to work" checkbox and the events filter (Inertia v3), so the UI reacts at once even when the server is busy.                                           | Browser test for the checkbox with a slow response.                        |

## 9. Phase 5: documentation

Done together with this plan:

- `README.md`: eleven permissions, the Reports and Languages features, account enable/disable, `/` needs sign-in, `/reports` route, current production password policy, project structure (middleware, all services, `lang`, tests), the load and security test, the SQLite concurrency note.
- `docs/API.md`: authorization table, shared props, broken rows of the endpoint index, the reports endpoints, `PUT /accounts/{account}/status`, account props and delete rule, profile `locale`, password policy.
- `docs/openapi.yaml`: `reports.manage`, Reports tag and paths, `/accounts/{account}/status`, `/` needs sign-in, `Locale`, shared props `locale`/`locales`/`translations`, `Account.is_enabled`, `locale` in profile and account requests, the password description.
- `docs/flows/create-user.md`: eleven permissions and the current password policy.
- New: [`performance-security-report.md`](performance-security-report.md) and this plan.

Ongoing:

| Step | Change                                                                                                                                                                                    |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 5.1  | Every pull request that changes a route, a prop or a rule updates README, `docs/API.md`, `docs/openapi.yaml` and the affected flow in the same pull request (enforced for routes by 0.3). |
| 5.2  | Mark finished plans (`docs/*-plan.md`) as done or move their still valid content into README; plans that only describe finished work are deleted after approval.                          |
| 5.3  | A flow document for reports (`docs/flows/reports.md`) like the other flows, once Phase 2.5 settles the report rules.                                                                      |

## 10. Order, size and risk

| Phase | Size | Risk   | Depends on | Note                                                                   |
| ----- | ---- | ------ | ---------- | ---------------------------------------------------------------------- |
| 0     | S    | Low    | —          | Do first.                                                              |
| 1     | M    | Medium | 0          | 1.1 alone fixes most of the slowness; 1.5 and 1.6 touch the frontend.  |
| 2     | M    | Medium | 0          | 2.2 needs a product decision; 2.3 (CSP) needs careful browser testing. |
| 3     | L    | Medium | 0, 1.2     | Pure refactor, guarded by the feature tests.                           |
| 4     | L    | Medium | 3.1        | Pure refactor, guarded by the browser tests.                           |
| 5     | S    | Low    | —          | Ongoing.                                                               |

## 11. Definition of done

- `composer ci:check` and `composer test:browser` green.
- Load test with 100 users: no `5xx`, p95 below 1 s for pages and changes, exports below 3 s p95, every security check passing (except the informational "Secure cookie over HTTP").
- The security report updated with the new numbers and every problem marked fixed or accepted.
- README, `docs/API.md`, `docs/openapi.yaml` and the flows match the code (route test 0.3 green).
