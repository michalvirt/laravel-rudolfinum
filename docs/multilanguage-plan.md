# Multilanguage Plan (Czech and English)

Status: **decisions confirmed, waiting for the final "go"**. Nothing is implemented yet. Section 9 lists the answered questions; none are open.

Stack: Laravel 13, Inertia React 19, MUI 9, TypeScript, Vite, Wayfinder, Pest. There is no i18n library today, and `@mui/x-date-pickers` and `@mui/x-data-grid` are not installed.

## 1. Goal

The whole application works in **Czech and English**. **Czech is the default for everyone**: existing users, new users and guests. A signed-in user chooses the language in their settings and it is **stored in the database** (`users.locale`), the same way as the colour scheme (`users.color_scheme`).

Out of scope: translation of user-generated data (event names, objects, category labels, sheet comments, names of people) and the Czech text that comes from the Google Sheet.

## 2. Decisions

| Topic               | Decision                                                                                                                                                                                             |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Locales             | `cs` and `en`, as a new enum `App\Enums\Locale` (`Cs`, `En`).                                                                                                                                        |
| Default             | `cs` for guests (`config('app.locale')`, `APP_LOCALE=cs`) and for every user (column default `cs`, existing rows get it from the migration).                                                         |
| Storage             | `users.locale`, string, not null, default `cs`.                                                                                                                                                      |
| Where the user sets | The **"Edit profile" dialog** on `/` (`welcome.tsx`), next to "Theme". It reuses `PUT /profile`, so there is no new route or controller for signed-in users (section 4.3).                           |
| Applying the locale | A `SetLocale` middleware in the `web` group: signed-in user -> `users.locale`, guest -> `config('app.locale')`.                                                                                      |
| Frontend i18n       | A **small custom `useTranslation()` hook** and no new npm package (recommended, section 5.1). Dictionaries are the Laravel files `lang/cs.json` and `lang/en.json`, shared once per page by Inertia. |
| Backend messages    | Translated on the server with `__()` / `trans_choice()` in the request locale: flash messages, validation, enum labels, exports.                                                                     |
| Emails              | **Decided:** rendered in the language of the **recipient** (`users.locale`). The per-action language setting is no longer used for the text.                                                         |
| Guests              | Always Czech. **Decided:** no language switcher on the login page for now (section 5.8 stays out of scope).                                                                                          |
| No mixed UI         | A page is migrated completely (every string, `aria-label`, `title`, placeholder, snackbar) in one step. A page is never half-translated.                                                             |

## 3. Current state (audit)

### 3.1 Where the text lives

| Area                   | Files                                                                                                                                                                                                                                                                                                 | State                                                                                                                                                                                                                       |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pages (React)          | `resources/js/pages/`: `login.tsx` (79 lines), `welcome.tsx` (362), `calendar.tsx` (317), `plan-calendar-view.tsx` (369), `plan-calendar-edit.tsx` (698), `plan-categories.tsx` (276), `plan-import.tsx` (767), `accounts.tsx` (617), `email-notifications.tsx` (744)                                 | English text hard-coded in JSX, `label=`, `aria-label`, dialog titles, table headings, empty states, `<Head title>`.                                                                                                        |
| Components             | `resources/js/components/`: `plan-day-row`, `plan-staff-grid`, `plan-month-navigation`, `plan-events-filter-toggle`, `plan-export-menu`, `plan-object-chip`, `color-scheme-toggle`, `confirm-dialog`, `confirm-delete-dialog`, `responsive-table`, `flash-snackbar`, `page-header`, `local-date-time` | English text and `aria-label`s. `local-date-time.tsx` hard-codes `toLocaleString('en-US')`.                                                                                                                                 |
| Layout                 | `resources/js/layouts/app-layout.tsx` (348)                                                                                                                                                                                                                                                           | Navigation items, drawer, "Log out", user label.                                                                                                                                                                            |
| Lookup tables in pages | `email-notifications.tsx` (`sendModeLabels`, `languageLabels`), `welcome.tsx` (`colorSchemeLabels`), `resources/js/types/auth.ts` (permission values)                                                                                                                                                 | Labels are `Record<string, string>` constants, they move to the dictionary.                                                                                                                                                 |
| Flash messages         | About 30 `Inertia::flash(...)` calls in `app/Http/Controllers/*` (for example `ProfileController`, `AccountController`, `PlanEventCategoryController`, `PlanImportController`, `EmailNotificationSendController`)                                                                                     | English, built with string interpolation (`"Category {$label} was created."`). Some contain counts.                                                                                                                         |
| Validation             | `app/Http/Requests/*`, `ValidationException::withMessages` in `PlanEventCategoryController`, `PlanImportController`, `GoogleSheetImporter`, `LoginRequest` (`auth.failed`, `auth.throttle`)                                                                                                           | `lang/` has only `email_notifications.php`. There is **no** `validation.php`, `auth.php` or `passwords.php`, so the Laravel defaults (English) apply. Custom messages are English literals.                                 |
| Email notifications    | `lang/{cs,en}/email_notifications.php`, `app/Services/EmailNotifier.php`, `app/Mail/EmailNotificationMail.php`, `resources/views/mail/email-notification.blade.php`, `app/Enums/EmailNotificationLanguage.php`                                                                                        | Already translated. The language is a **per-action setting** (`email_notification_action_settings.language`), not the language of the receiver. Subject and body are rendered once and stored in `email_notifications_log`. |
| Enum and model labels  | `Permission::label()`, `EmailNotificationAction::defaultLabel()` (stored in `email_notification_action_settings.label` and editable), `PlanCalendarEventsFilter`, `ImportStatus`, seeded permission group names (`Administrators`, `Planners`, `Viewers`)                                             | English literals. Group names and action labels are data in the database (section 4.7).                                                                                                                                     |
| Exports                | `app/Services/PlanCalendarExportTable.php` (`HEADINGS`), `PlanCalendarXlsxExporter.php`, `PlanCalendarPdfExporter.php`, `resources/views/exports/plan-calendar-pdf.blade.php`                                                                                                                         | English headings, title ("Plan calendar") and empty text ("No events in this month."). Dates are `d.m.Y`. The PDF already uses DejaVu Sans, so diacritics work.                                                             |
| Dates on the server    | `PlanCalendarBuilder` and `CalendarController` use `translatedFormat('F Y' / 'l' / 'D')`                                                                                                                                                                                                              | They follow `app()->getLocale()` (Laravel also sets the Carbon locale), so they become Czech as soon as the locale is set. Needs a check of the Czech month form.                                                           |
| Dates in the browser   | `resources/js/components/local-date-time.tsx` (the only `toLocale*`/`Intl` use)                                                                                                                                                                                                                       | `en-US` hard-coded.                                                                                                                                                                                                         |
| HTML shell             | `resources/views/app.blade.php`                                                                                                                                                                                                                                                                       | `<html lang>` already uses `app()->getLocale()`, so it is correct once `SetLocale` runs. `<title>` comes from `createInertiaApp`.                                                                                           |
| MUI built-in texts     | `resources/js/app.tsx` (`createTheme`, no locale), `TablePagination` in the admin tables                                                                                                                                                                                                              | MUI components (pagination "Rows per page", etc.) are English. `csCZ`/`enUS` from `@mui/material/locale` are needed. No date pickers or DataGrid exist.                                                                     |
| Config                 | `config/app.php` (`locale` default `en`, `fallback_locale` `en`, `faker_locale` `en_US`), `.env`, `.env.example` (`APP_LOCALE=en`), `.env.production.example`, `compose.yaml` (`APP_LOCALE: ${APP_LOCALE:-en}`)                                                                                       | All default to English. `phpunit.xml` does not set `APP_LOCALE`, so tests currently use the developer's `.env`.                                                                                                             |
| Google Sheet importer  | `GoogleSheetImporter` messages, `GoogleSheetImportSetting.last_import_message`                                                                                                                                                                                                                        | English text, and the message is **stored** in the database (section 4.7).                                                                                                                                                  |

### 3.2 Colour scheme as the model

`ColorScheme` enum, `UpdateColorSchemeRequest`, `ColorSchemeController` (session toggle), `ProfileController::update` + `UpdateProfileRequest` (saved value, `required` + `Rule::enum`), migration `2026_11_07_134229_add_color_scheme_to_users_table`, `User` (`$attributes`, `casts()`, `#[Fillable]`, docblock), `HandleInertiaRequests` (shared props), `resources/js/types/global.d.ts` and `auth.ts`, `tests/Feature/ColorSchemeTest.php`. The locale follows the same shape. There is no session toggle for signed-in users because the language is a permanent choice.

## 4. Backend plan

### 4.1 Data model

- Migration `add_locale_to_users_table`: `$table->string('locale')->default('cs')->after('color_scheme')`. Adding a not-null column with a default fills every existing row with `cs`, so no separate backfill is needed. `down()` drops the column.
- `App\Enums\Locale: string` with `Cs = 'cs'`, `En = 'en'`, and helpers: `label()` (native names "Čeština", "English", never translated), `default(): self` (from `config('app.locale')`), `values(): list<string>`.
- `User`: `'locale' => 'cs'` in `$attributes`, `'locale' => Locale::class` in `casts()`, `locale` in `#[Fillable]`, `@property Locale $locale` in the docblock, and `HasLocalePreference` (`preferredLocale(): string`).
- `UserFactory`: default `Locale::Cs` (same as the database), plus states `czech()` and `english()` (like the `PermissionGroupFactory` states). `UserSeeder`/`DatabaseSeeder` need no change.
- `EmailNotificationLanguage` has the same values (`en`, `cs`). Emails use the receiver locale (decided), so it becomes redundant and is replaced by `Locale` in a separate cleanup (phase 6).

### 4.2 Locale resolution

- `app/Http/Middleware/SetLocale.php`, registered in `bootstrap/app.php` in `$middleware->web(append: [...])` **before** `HandleInertiaRequests` (it needs the session and the authenticated user, and the shared props must see the right locale).
- Rule: `$request->user()?->locale->value ?? config('app.locale')`; then `app()->setLocale($locale)`. If a guest switcher is accepted, the session value is read for guests only (section 5.8).
- `config/app.php`: `locale` default `cs`, `fallback_locale` stays `en` (a missing Czech key shows English, not a raw key; the key-parity test prevents it anyway), `faker_locale` unchanged (`en_US`, tests use Czech names explicitly).
- `.env.example`, `.env.production.example`, `compose.yaml`: `APP_LOCALE=cs`. `.env` is local and not committed. `phpunit.xml` and `phpunit.browser.xml` get an explicit `APP_LOCALE` so tests no longer depend on a developer's `.env` (section 7).
- Console and scheduled commands (the Google Sheet import) have no user, so they run in `config('app.locale')`.

### 4.3 Updating the locale

- `UpdateProfileRequest` gets `'locale' => ['required', Rule::enum(Locale::class)]`, the same as `color_scheme`. `ProfileController::update` already saves `validated()`. After saving it calls `app()->setLocale($user->locale->value)` **before** `Inertia::flash`, so the confirmation ("Your profile was updated.") is already in the new language.
- No new route for signed-in users, so `routes/web.php` and Wayfinder gain nothing for this. Wayfinder is regenerated only if the optional guest switcher adds `PUT /locale` (then `LocaleController` + `UpdateLocaleRequest`, route `locale.update` in the `guest` group).
- Accounts: `StoreAccountRequest` and `UpdateAccountRequest` accept an optional `locale` (default `cs`) so an administrator can create an English-speaking user. **Decided: yes**, an administrator can set the language of a user (small, optional select).
- `ProfilePasswordController` is not touched: the password dialog is not a settings page for the language.

### 4.4 Shared Inertia props (`HandleInertiaRequests`)

- `locale` (the active locale value), `locales` (`[{value, label}]` for the switcher, as a once prop) and `translations` (the dictionary of the active locale, `Inertia::once(...)` so it is not resent on every visit; it is keyed by locale so it refreshes after a change).
- `auth.user` gets `locale` (the saved value, like `color_scheme`).
- Update `resources/js/types/global.d.ts` (`sharedPageProps`) and `auth.ts` (`Locale = 'cs' | 'en'`, `User.locale`).

### 4.5 Laravel framework strings

- Run `php artisan lang:publish` to get `lang/en/{auth,pagination,passwords,validation}.php` (the default dictionary is in the framework and is only published on request). **Czech needs a translation source**: either (a) I write `lang/cs/*.php` myself from the English files (about 150 strings, reviewed by you), or (b) install `laravel-lang/lang`, which needs your approval. Recommended: (a), no new dependency.
- Add `attributes` for the form fields in `validation.php` (`email`, `password`, `name`, `surname`, `phone`, `color_scheme`, `locale`, ...), so messages read naturally in Czech.
- Replace English literals in `ValidationException::withMessages` and in request `messages()` with `__('validation.custom...')` or `__('messages...')` keys. `auth.failed` and `auth.throttle` come with the published files.

### 4.6 Flash messages and enum labels

- Every `Inertia::flash` message becomes `Inertia::flash('success', __('flash.profile.updated'))` with parameters (`__('flash.category.created', ['label' => $label])`) and `trans_choice` for counts ("Sent N waiting notifications.": Czech needs the forms for 1, 2-4 and 5+, written as `one|few|other` in Laravel's `a|b|c` syntax with a `{1} ... |[2,4] ... |[5,*] ...` selector).
- Dictionary file: flash and similar server messages live in `lang/{locale}.json` under a `flash.` prefix (section 5.2), so one file per language holds all application text; the framework groups stay in `lang/{locale}/*.php`.
- `Permission::label()`, `PlanCalendarEventsFilter`, `ImportStatus` and similar enum labels become `__("enums.permission.{$this->value}")`. The frontend receives the translated label from the server where the server already sends a label, otherwise from the dictionary.

### 4.7 Data that holds text (decide, not translate blindly)

- `email_notification_action_settings.label` ("Google Sheet import", ...) is editable by administrators. Existing rows keep their text. New defaults (`defaultLabel()`) are created in the default language (`cs`). Not translated per user.
- Permission group names (`Administrators`, `Planners`, `Viewers`) are data and `PermissionGroupName` uses them in logic. **Decided:** they stay as they are in the database and are shown as stored (no lookup in the UI, no renaming of rows).
- `GoogleSheetImportSetting.last_import_message` and `EmailNotificationLog.error_message` are stored text in the locale of whoever (or whatever, for the scheduler: `cs`) ran the job. They are treated as log data and not re-translated.

### 4.8 Emails and notifications

- `EmailNotifier::notify()` renders `subject` and `body` **per receiver** with `trans(..., $receiver->locale->value)` and writes `language` of the log from the receiver locale. `EmailNotificationActionSetting.language` is no longer used for the text (**decided**: recipient's language). The column and the `EmailNotificationLanguage` enum are removed in a follow-up migration after the new behaviour is released.
- `EmailNotifier::send()` sends `Mail::to($user)` (not the bare address) or `->locale($log->language->value)`, so Laravel switches the locale while the message is built. The `mail.email-notification` view stays a raw body.
- The placeholders `:date` and event names need the date in a locale-neutral form today (`Y-m-d`); the Czech format (`j. n. Y`) can be applied per receiver. Check the strings with `{1}/{2-4}/{5+}` forms in `email_notifications.php` if counts are added.
- The notification settings page (`email-notifications.tsx`) loses its per-action `language` select (and `UpdateEmailNotificationSettingRequest` validation of `language`), because the language comes from each recipient.

### 4.9 Exports

- Generated in the **locale of the requester** (the middleware already applied it): headings, title and empty text come from `__('exports.plan_calendar...')`; `PlanCalendarExportTable::HEADINGS` becomes a method returning translated headings.
- `plan-calendar-pdf.blade.php`: `<title>`, `<h1>`, the weekday (`translatedFormat('D')`) and the empty row use translations. The date format `d.m.Y` stays for both languages.
- `PlanCalendarXlsxExporter`: headings translated, sheet title (the month `Y-m`) and the file name (`plan-calendar-YYYY-MM`) stay neutral. Cell format `dd.mm.yyyy` stays.
- The export has no automated tests today (decision in `docs/responsive-design-plan.md`). I propose one small feature test for the headings only (section 7).

### 4.10 Dates on the server

- `translatedFormat` already localizes month and weekday names. After `SetLocale` the monthly calendar, the plan calendar and the export become Czech. Verify the Czech form of `F Y` ("listopad 2026", not the genitive) and the short weekday (`D`) in `CalendarController` and the PDF.
- `fullName()` stays `name surname` for both languages.

## 5. Frontend plan

### 5.1 Approach: options and recommendation

| Option                                                               | Pros                                                                                                                                                             | Cons                                                                                                                                                                |
| -------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A. `react-i18next` (+ `i18next`)                                     | Mature, plurals through `Intl.PluralRules`, namespaces, lazy loading, large community.                                                                           | Two new npm dependencies (**needs your approval**), a second place for backend text, typed keys need extra declaration merging, more setup than a 9-page app needs. |
| B. **Custom `useTranslation()` hook + dictionary shared by Inertia** | No dependency, one dictionary file per language for backend **and** frontend, typed keys from `lang/en.json`, about 60 lines, uses `Intl` for plurals and dates. | We maintain a small piece of code (interpolation, plurals). No lazy loading (not needed: only the active language is sent).                                         |

**Recommendation: B.** The application is small, the server already knows the language (the user's column), and sharing one dictionary through Inertia avoids a second source of truth. If you prefer A, only section 5.3 changes (the hook is replaced by `useTranslation` from `react-i18next`); the file structure and the migration phases stay the same. I will not add any npm package without approval.

### 5.2 Dictionary files and key naming

- `lang/cs.json` and `lang/en.json`: flat objects with dotted keys. Laravel loads them natively (`__('profile.edit.title')` works on the server, too), and Vite imports them for types.
- Key convention: `area.element.purpose`, lower case, dots, one level of area per page or component: `nav.plan_calendar`, `profile.edit.title`, `profile.edit.save`, `plan_calendar_view.export.xlsx`, `categories.delete.confirm`, `common.save`, `common.cancel`, `flash.category.created`, `enums.permission.accounts.manage`. Shared words (`common.*`) are used instead of repeating "Save" and "Cancel".
- Plurals: `key_one`, `key_few`, `key_other` (picked with `Intl.PluralRules(locale)`; Czech needs `one` for 1, `few` for 2-4 and `other` for 0 and 5+). Server messages that need plurals use `trans_choice` and keep the keys in the PHP-style `a|b|c` string. If a message is needed on both sides, it exists once per side with the same meaning.
- Interpolation: `{name}` placeholders in the frontend (`t('categories.created', { label })`). Server messages keep Laravel's `:name`.
- `resources/js/lang/` is **not** created; the frontend imports `../../lang/en.json` only as a type.

### 5.3 The hook

- `resources/js/hooks/use-translation.ts`: reads `locale` and `translations` from `usePage().props`, returns `{ t, locale, formatDate, formatDateTime, formatNumber }`.
- `t(key, params?)`: `key` is typed as `keyof typeof en` (plus the plural base keys), unknown keys are a TypeScript error. A missing runtime key returns the key and logs a warning in development.
- Plural call: `t('count.events', { count })`.
- Date and number helpers use `Intl.DateTimeFormat` / `Intl.NumberFormat` with the active locale (`cs-CZ`, `en-US`).
- `resources/js/components/local-date-time.tsx` keeps its UTC-first rendering (it avoids hydration mismatch) and takes the locale from the hook instead of the hard-coded `en-US`.

### 5.4 MUI locale

- `app.tsx`: build one theme per locale: `createTheme(options, csCZ)` / `createTheme(options, enUS)` with `csCZ` and `enUS` from `@mui/material/locale`, so `TablePagination`, `Pagination` and similar text follow the language.
- `withApp` only sees the initial page props. Because the language changes rarely and the saved value changes the server state, the profile save does a **full page reload** (`router.put(..., { onSuccess: () => window.location.reload() })` or `router.reload`, to be checked in a spike) so the theme, the dictionary and `<html lang>` are all correct. The alternative is a small `LocaleThemeProvider` inside `AppLayout` that reads `usePage().props.locale`.
- `<html lang>` and the `<title>` come from the server (`app()->getLocale()`) and from the translated page titles passed to `<Head>`.
- There are no MUI date pickers or DataGrid. If they are added later: `LocalizationProvider` with `adapterLocale` and the `localeText` of the grid.

### 5.5 Language switcher component

- `resources/js/components/language-select.tsx`: a MUI `TextField select` (or `ToggleButtonGroup`) of `locales`, used in the "Edit profile" dialog next to "Theme", inside the same `<Form>` and the same `PUT /profile`. Options are shown with their native names ("Čeština", "English").
- Unlike `color-scheme-toggle.tsx`, there is no quick toggle in the app bar for signed-in users (**decided:** the language is changed only in the profile settings).

### 5.6 Login page

Guests see Czech. The server-side `auth.failed`/`auth.throttle` errors are Czech too. An optional switcher is described in 5.8.

### 5.7 TypeScript

`global.d.ts`: `locale: Locale`, `translations: Record<string, string>`. `types/auth.ts`: `Locale = 'cs' | 'en'` and `User.locale`. A type `TranslationKey = keyof typeof import('../../../lang/en.json')`.

### 5.8 Optional: language on the login page

A small switcher on `login.tsx` (and the 419/expired screens) that calls `PUT /locale` (guest route, session key `locale`, validated with `Rule::enum(Locale::class)`). `SetLocale` reads the session for guests only. After login, the saved user locale wins and the session key is forgotten. **Out of scope** (decided: guests see only Czech for now); kept here only as a later option. It needs a `LocaleController`, `UpdateLocaleRequest`, a route, regenerated Wayfinder and 3 more tests.

## 6. Migration strategy for the strings

Rule: **no mixed-language UI**. Infrastructure is merged first, but the default is switched to Czech only when the shared layout and the pages are done, so users never see Czech navigation above an English page. During the work `APP_LOCALE` stays `en`; the default flips to `cs` in the last UI phase (a one-line change plus the migration default, which is deployed together).

| Phase | Scope                                                                                                                                                                                                                       | Files                                                                                                                                                                                                                                                                                                                                        | Effort   |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- |
| 0     | Infrastructure: migration, `Locale` enum, `User`, factory, `SetLocale`, `config/app.php`, `phpunit*.xml`, `HandleInertiaRequests`, `use-translation`, `language-select`, empty `cs.json`/`en.json`, MUI locale, parity test | `database/migrations/*_add_locale_to_users_table.php`, `app/Enums/Locale.php`, `app/Models/User.php`, `database/factories/UserFactory.php`, `app/Http/Middleware/SetLocale.php`, `bootstrap/app.php`, `config/app.php`, `HandleInertiaRequests.php`, `resources/js/hooks/use-translation.ts`, `resources/js/app.tsx`, `resources/js/types/*` | 1 day    |
| 1     | Shared layer: navigation, drawer, flash snackbar, dialogs, page header, table component, dates                                                                                                                              | `layouts/app-layout.tsx`, `components/{flash-snackbar,confirm-dialog,confirm-delete-dialog,responsive-table,page-header,page-container,responsive-dialog,local-date-time,color-scheme-toggle}.tsx`                                                                                                                                           | 0.5 day  |
| 2     | Login and profile (`welcome.tsx`): translated, locale select in "Edit profile", `UpdateProfileRequest`, `ProfileController`, `ProfilePasswordController` flash                                                              | `pages/login.tsx`, `pages/welcome.tsx`, the two requests and controllers, Czech `lang/cs/{auth,validation,passwords,pagination}.php` and `lang/en/*` (published)                                                                                                                                                                             | 1 day    |
| 3     | Plan calendar view, monthly calendar and their components, enum filter labels, server date names                                                                                                                            | `pages/{plan-calendar-view,calendar}.tsx`, `components/{plan-day-row,plan-staff-grid,plan-month-navigation,plan-events-filter-toggle,plan-export-menu,plan-object-chip,attention-sx}`, `PlanCalendarBuilder`, `CalendarController`, `PlanCalendarAvailabilityController`                                                                     | 1 day    |
| 4     | Plan calendar edit and categories                                                                                                                                                                                           | `pages/{plan-calendar-edit,plan-categories}.tsx`, `PlanEventController`, `PlanEventObjectController`, `PlanEventAssignmentController`, `PlanEventCategoryController`                                                                                                                                                                         | 1.5 days |
| 5     | Admin pages: accounts, plan import, email notifications; permission and notification labels                                                                                                                                 | `pages/{accounts,plan-import,email-notifications}.tsx`, `AccountController`, `AccountPasswordController`, `PlanImportController`, `PlanImportRunController`, `PlanImportChangeController`, `EmailNotification*Controller`, `Permission`, `EmailNotificationAction`, `GoogleSheetImporter` messages                                           | 2 days   |
| 6     | Emails: per-recipient locale, `lang/{cs,en}/email_notifications.php` check, `EmailNotifier`, `Mail::to($user)`                                                                                                              | `app/Services/EmailNotifier.php`, `app/Mail/EmailNotificationMail.php`, `lang/*/email_notifications.php`, `email-notifications.tsx` (language select)                                                                                                                                                                                        | 0.5 day  |
| 7     | Exports                                                                                                                                                                                                                     | `PlanCalendarExportTable`, `PlanCalendarXlsxExporter`, `PlanCalendarPdfExporter`, `resources/views/exports/plan-calendar-pdf.blade.php`                                                                                                                                                                                                      | 0.5 day  |
| 8     | Switch the default to Czech (`APP_LOCALE=cs`, env examples, `compose.yaml`), update the existing tests, docs, a manual pass in both languages and both color schemes                                                        | `.env.example`, `.env.production.example`, `compose.yaml`, tests, docs                                                                                                                                                                                                                                                                       | 1 day    |

Total: about 9 working days including the Czech translations (the Czech text needs a review by a native speaker, section 9). A grep check `rg ">[A-Z][a-z]+ [a-z]" resources/js` (and for `label=`, `aria-label=`, `title=`, `placeholder=`) after each phase finds strings that are still hard-coded.

## 7. Testing

Follow `.cursor/skills/testing-best-practices/SKILL.md`: Pest feature tests, factories, a test for each behaviour and its important failure, nothing beyond.

**New feature tests** (`tests/Feature/LocaleTest.php`, modelled on `ColorSchemeTest.php`):

- The saved locale of a new user and of a user created without a value is `cs`; the migration gives existing rows `cs`.
- Guests get Czech (`App::getLocale()` is `cs`, shared `locale` is `cs`, `<html lang="cs">`), also on `login`.
- A signed-in user with `en` gets English (middleware applies the locale, shared props `locale` and `translations`, `<html lang="en">`).
- `PUT /profile` saves `cs` and `en` and rejects an invalid or missing locale (database unchanged); requires authentication.
- The flash message after saving the profile is in the **new** language.
- Server messages: a validation error and a flash message in each language (one example each), `trans_choice` with 1, 2 and 5 (Czech forms).
- Emails: the notification is rendered in the language of the receiver (two receivers with different locales get different subjects); the sent mail uses the receiver locale.
- Exports: the headings of the export table in `cs` and `en` (one small test; the export file itself stays a manual check).
- Accounts: an administrator can set the locale of a new account, the default is `cs` (if question 5 is accepted).
- Optional guest switcher (if accepted): the session locale is used by guests and dropped after login.

**Parity test** (`tests/Unit/TranslationFilesTest.php`): `lang/cs.json` and `lang/en.json` have identical key sets, no empty values, the same `{placeholders}` per key, and the plural keys have the forms each language needs (`one`, `few`, `other` for `cs`; `one`, `other` for `en`). The same for `lang/cs/*.php` against `lang/en/*.php`.

**Existing tests that must change** (not deleted):

- `phpunit.xml` / `phpunit.browser.xml`: set `APP_LOCALE` so no test depends on `.env`. Recommended: the suite runs with the application default (`cs`), and a few tests create an `english()` user.
- Feature tests that assert English text: `PlanAvailabilityDeselectTest` (flash text and `(empty)`), `EmailNotificationTest` ("Import status: Success", "New rows: 3", the `en`/`cs` template assertions), `PlanImportTest` (`does not contain any rows`), `CalendarTest` and `PlanCalendarViewTest` (month labels such as "November 2026"), `AccountManagementTest`, `PlanCategoryTest`, `ProfileTest`, `AuthenticationTest` (validation messages). They are updated to the Czech text, or use the `english()` factory state when the English wording is the subject of the test.
- Browser tests (`tests/Browser/*.php`: `ProfilePageTest`, `ColorSchemeToggleTest`, `AppLayoutTest`, `AdminTablesLayoutTest`, `MonthlyCalendarLayoutTest`, `PlanCalendarViewLayoutTest`, `PlanCalendarEditActionsTest`, `PlanCalendarEventsFilterTest`, `PlanAvailabilityDeselectTest`) use `assertSee('Edit profile')`, `click('...')` and similar. Create the test users with `->english()` (smallest diff) and add one `ProfilePageTest` case that switches the language to English in the dialog and checks the visible texts and no overflow in the longer Czech text at 360px.
- The CI `browser` job (`.github/workflows/tests.yml`) needs no change.

**Manual checks**: every page in `cs` and `en`, light and dark, at 360px (Czech words are longer, so wrapping and `noWrap` truncation need a look), the export in both languages on phone and tablet, an email in each language.

Commands: `php artisan test --compact --filter=Locale`, `vendor/bin/pint --dirty --format agent`, `npm run types:check`, `npm run check`, `composer types:check`. The complete suite is for you to run at the end.

## 8. Documentation and rollout

**Docs to update**

- `docs/API.md`: `users.locale` in the `PUT /profile` table (next to `color_scheme`), the shared props `locale`, `locales`, `translations`, the optional `PUT /locale`, language of flash and validation messages, language of emails and exports.
- `docs/openapi.yaml`: `locale` in the profile request schema and in the shared props schema, the optional `/locale` path.
- `docs/flows/email-notifications.md` (language of the notification = language of the receiver, the template path `lang/{locale}/email_notifications.php`), `docs/flows/create-user.md` (default locale `cs`, optional locale on the account), `docs/flows/assign-event-to-user.md` (the paragraph about the theme gets the language next to it).
- `README.md`: Features table (a "Languages" row), the `users` model diagram (`string locale "cs or en"`), Configuration (`APP_LOCALE=cs`, `APP_FALLBACK_LOCALE=en`), Project structure (`lang/`, `resources/js/hooks/use-translation.ts`), "How to add a language" (a `Locale` case, two dictionaries, `lang/{locale}/*.php`, MUI locale).
- `docs/responsive-design-plan.md`: change the sentence "UI texts are English only" to a link to this plan once it is implemented.

**Rollout**

- Deploy the migration and the code together. Existing users get `cs` and so see Czech immediately after the deploy, so release when phases 1 to 8 are all merged, not earlier.
- `.env.production.example` and `compose.yaml` get `APP_LOCALE=cs` and `APP_FALLBACK_LOCALE=en`. Servers with an existing `.env.production` that sets `APP_LOCALE=en` must change it, otherwise guests and the scheduler stay English. Add this to the release notes.
- `php artisan config:cache` (done by `docker/entrypoint.sh`) picks the new values on the next start. No new PHP extension (the image already has `intl`, `gd`, `zip`).
- The notification log keeps old rows in their stored language.

## 9. Risks and open questions

**Risks**

- The volume of strings (about 6,000 lines of React plus about 30 flash messages): mitigated by phases and the grep check. Czech grammar (cases, plural forms with names, "(a)" gender endings in emails) needs care, so messages use full sentences and parameters, not concatenation.
- Mixed language if a phase is skipped or a string is missed: the default switches to Czech only in phase 8.
- Czech text is longer than English: layouts tested at 360px.
- The Czech translations are written by me: they need a review by a native speaker, especially validation messages and emails.
- Tests that assert English text break at once when the default changes: listed in section 7.
- Stored text (labels, import messages, group names) stays in one language, see section 4.7.

**Open questions for you** (my recommendation in brackets)

**Answered**

1. **Emails:** in the language of the recipient (`users.locale`); the per-action language setting is removed in a cleanup.
2. **Guests:** no language switcher on the login page for now, Czech only.
3. **Quick switch** in the app bar: no, the language is changed only in the profile settings.
4. **Where in settings:** the "Edit profile" dialog next to "Theme".
5. **Accounts:** administrators can set the language of a new or existing user (optional select, default Czech).
6. **Exports:** the language is a per-user setting that applies to all actions, so XLSX and PDF headings and weekdays use the language of the person who downloads them.
7. **Database labels and permission group names:** used as they are stored today, without translation or mapping (my reading of "use actually"; tell me if you meant something else).
8. **Czech translations:** I translate, you review. `lang/cs/*.php` is written by hand, no `laravel-lang/lang`.
9. **Frontend library:** custom `useTranslation()` hook, no `react-i18next`.

10. **Date format:** `cs-CZ` for Czech (`7. 11. 2026 18:36`), English stays `en-US`.

**Still open:** nothing. Only the final "approved" is needed to start.

## 10. Acceptance criteria

- [ ] `users.locale` exists (string, not null, default `cs`), every existing user is `cs`, `Locale` enum, cast, fillable and factory states are in place.
- [ ] Guests, new users and existing users see Czech by default; `<html lang="cs">`.
- [ ] A signed-in user changes the language in "Edit profile"; it is saved in the database, applied at once (texts, MUI components, dates, `<html lang>`) and kept after the next login.
- [ ] `SetLocale` applies the user locale on every web request; console jobs run in the default locale.
- [ ] No hard-coded English text is left in `resources/js` (pages, components, layout, `aria-label`, titles), in controllers (flash messages), in requests and enums (labels) or in the export views.
- [ ] Validation, authentication and password messages are available in Czech and English.
- [ ] Emails are rendered and sent in each recipient's language (`users.locale`); the log stores the language used; the per-action language setting is gone from the UI.
- [ ] XLSX and PDF headings and weekday names follow the agreed language; diacritics print correctly.
- [ ] `lang/cs.json` and `lang/en.json` (and the `lang/cs`/`lang/en` PHP files) have identical keys; the parity test passes.
- [ ] Existing tests are updated, new feature tests pass, browser tests pass in CI, `types:check`, `check`, Pint and Larastan are clean.
- [ ] `README.md`, `docs/API.md`, `docs/openapi.yaml`, `docs/flows/*` and the env examples are updated; the rollout note about `APP_LOCALE` is in the release notes.
- [ ] No new dependency was added without your approval.

## 11. Approval

Reply "approved" and I will start with Phase 0 and Phase 1, then continue in the order of section 6. I will run the narrow tests after each phase and ask you to run the full suite at the end.
