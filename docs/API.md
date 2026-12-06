# HTTP API reference

Machine-readable specification: [`openapi.yaml`](openapi.yaml) (OpenAPI 3.1). Interactive view: [`swagger.html`](swagger.html).

```bash
php -S localhost:8081 -t docs
# open http://localhost:8081/swagger.html
```

## Overview

The application has **no separate REST or token API**. Every endpoint is a session-authenticated web route of a Laravel + Inertia application:

| Kind     | Methods                          | Response                                                                        |
| -------- | -------------------------------- | ------------------------------------------------------------------------------- |
| Page     | `GET`                            | Inertia page: HTML document, or JSON page object when `X-Inertia: true` is sent |
| Mutation | `POST`, `PUT`, `PATCH`, `DELETE` | Redirect back (`302`, `303` for the Inertia client) with a flash message        |
| JSON     | `POST /plan-import/tabs`         | `200` JSON, the only endpoint that always returns JSON                          |

Base URL in development: `http://localhost:8000`.

## Authentication

1. `GET /login` sets the session and `XSRF-TOKEN` cookies.
2. `POST /login` with `email`, `password` (and optional `remember`) signs the user in and regenerates the session id.
3. Send the session cookie on every request. Send the value of the `XSRF-TOKEN` cookie in the `X-XSRF-TOKEN` header on every non-GET request.
4. `POST /logout` ends the session.

Rate limit: 5 failed logins per email and IP, then a throttle message until the lockout expires.

```bash
# 1. get cookies
curl -c jar.txt http://localhost:8000/login -o /dev/null

# 2. read the CSRF token (URL-decoded) from the cookie jar
TOKEN=$(awk '$6=="XSRF-TOKEN"{print $7}' jar.txt | python3 -c 'import sys,urllib.parse;print(urllib.parse.unquote(sys.stdin.read().strip()))')

# 3. log in
curl -b jar.txt -c jar.txt -X POST http://localhost:8000/login \
  -H "X-XSRF-TOKEN: $TOKEN" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"michal.virt@gmail.com","password":"password"}'

# refresh the token from the updated jar before the next mutation
```

## Authorization

Routes are protected by `auth` and a `can:<permission>` gate.

| Permission                   | Endpoints                                                                                                                                                                               |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| none (public)                | `/up`                                                                                                                                                                                   |
| guest only                   | `GET/POST /login`                                                                                                                                                                       |
| authenticated                | `/`, `POST /logout`, `/profile*`, `PUT /color-scheme`, `/reports` (`GET`, `POST`), `PUT/DELETE /reports/{report}` (own reports, see below)                                              |
| `calendar.view`              | `GET /calendar`                                                                                                                                                                         |
| `plan-calendar.view`         | `GET /plan-calendar-view`, `PUT /plan-calendar-view/availability`, `PUT /plan-calendar-view/events-filter`, `GET /plan-calendar-view/export/xlsx`, `GET /plan-calendar-view/export/pdf` |
| `plan-calendar.edit`         | `/plan-calendar-edit*`, `/plan-events*`, `/plan-event-objects*`                                                                                                                         |
| `plan-categories.manage`     | `/plan-categories*`                                                                                                                                                                     |
| `plan-import.manage`         | `/plan-import*`                                                                                                                                                                         |
| `email-notifications.manage` | `/email-notifications*`                                                                                                                                                                 |
| `accounts.manage`            | `/accounts*`, `/permission-groups*`                                                                                                                                                     |
| `reports.manage`             | `PUT /reports/order`; also lets a user edit any report and set its status and administrator notes                                                                                       |

Three more permissions do not protect an endpoint, they only make a user receive an email notification: `importGoogleSheet.notification`, `planEventChange.notification` and `planAvailabilityRemoved.notification`. They can be set on a group or on a single account (`/accounts`).

Default groups: **Administrators** (all eleven permissions), **Planners** (`calendar.view`, `plan-calendar.view`, `plan-calendar.edit`, `planEventChange.notification`, `planAvailabilityRemoved.notification`), **Viewers** (`calendar.view`, `plan-calendar.view`, `planEventChange.notification`).

## Conventions

| Topic           | Rule                                                                                |
| --------------- | ----------------------------------------------------------------------------------- |
| Identifiers     | UUIDs                                                                               |
| Dates / months  | `YYYY-MM-DD` / `YYYY-MM`                                                            |
| Request bodies  | JSON (`application/json`) or form data                                              |
| `PUT`           | Resource routes also accept `PATCH`                                                 |
| Unauthenticated | Redirect to `/login`, `401` for JSON requests                                       |
| Forbidden       | `403` (missing permission, or a business rule such as deleting your own account)    |
| Not found       | `404` for unknown ids                                                               |
| Validation      | Browser: redirect back with `errors` prop. JSON (`Accept: application/json`): `422` |

Validation error body:

```json
{
    "message": "The email field is required.",
    "errors": { "email": ["The email field is required."] }
}
```

### Inertia page object

Send `X-Inertia: true` (and optionally `X-Inertia-Version`) on a `GET`:

```json
{
    "component": "plan-categories",
    "props": {
        "name": "Laravel",
        "auth": {
            "user": {
                "id": "…",
                "name": "Ada",
                "surname": "Admin",
                "email": "ada@example.com",
                "phone": null,
                "permission_group": "Administrators",
                "permissions": ["accounts.manage"]
            }
        },
        "errors": {},
        "categories": []
    },
    "flash": { "success": "Category Koncert was created." },
    "url": "/plan-categories",
    "version": "…"
}
```

Shared props on every page: `name`, `color_scheme`, `active_color_scheme`, `locale` (`cs` or `en`), `locales[]`, `translations` (the whole frontend dictionary of the locale, about 20 KB), `auth.user` (`null` for guests, otherwise with `locale` too) and `errors`. Flash data (`success`, `warning`) arrives on the page loaded after a mutation.

## Endpoint index

| Method | Path                                                            | Name                                                | Permission                        | Summary                                     |
| ------ | --------------------------------------------------------------- | --------------------------------------------------- | --------------------------------- | ------------------------------------------- |
| GET    | `/up`                                                           | none                                                | none                              | Health check                                |
| GET    | `/`                                                             | `home`                                              | auth                              | Home page                                   |
| GET    | `/login`                                                        | `login`                                             | guest                             | Login form                                  |
| POST   | `/login`                                                        | `login.store`                                       | guest                             | Sign in                                     |
| POST   | `/logout`                                                       | `logout`                                            | auth                              | Sign out                                    |
| PUT    | `/profile`                                                      | `profile.update`                                    | auth                              | Update your own profile                     |
| PUT    | `/profile/password`                                             | `profile.password.update`                           | auth                              | Change your own password                    |
| PUT    | `/color-scheme`                                                 | `color-scheme.update`                               | auth                              | Switch light or dark for the session        |
| GET    | `/reports`                                                      | `reports.index`                                     | auth                              | List reports                                |
| POST   | `/reports`                                                      | `reports.store`                                     | auth                              | Create a report                             |
| PUT    | `/reports/order`                                                | `reports.order`                                     | `reports.manage`                  | Save the priority order of the reports      |
| PUT    | `/reports/{report}`                                             | `reports.update`                                    | auth (author or `reports.manage`) | Update a report                             |
| DELETE | `/reports/{report}`                                             | `reports.destroy`                                   | auth (author or Administrators)   | Delete a report                             |
| GET    | `/calendar`                                                     | `calendar`                                          | `calendar.view`                   | Month calendar                              |
| GET    | `/plan-calendar-view`                                           | `plan-calendar-view`                                | `plan-calendar.view`              | Plan of a month (read-only)                 |
| PUT    | `/plan-calendar-view/availability`                              | `plan-calendar-view.availability`                   | `plan-calendar.view`              | Mark or clear an available day              |
| PUT    | `/plan-calendar-view/events-filter`                             | `plan-calendar-view.events-filter`                  | `plan-calendar.view`              | Choose my events or all events (session)    |
| GET    | `/plan-calendar-view/export/xlsx`                               | `plan-calendar-view.export.xlsx`                    | `plan-calendar.view`              | Download the month as XLSX                  |
| GET    | `/plan-calendar-view/export/pdf`                                | `plan-calendar-view.export.pdf`                     | `plan-calendar.view`              | Download the month as PDF                   |
| POST   | `/plan-events/{planEvent}/change-acknowledgement`               | `plan-events.change-acknowledgement`                | `plan-calendar.view`              | Assigned user confirms an accepted change   |
| GET    | `/plan-calendar-edit`                                           | `plan-calendar-edit`                                | `plan-calendar.edit`              | Plan editor                                 |
| PUT    | `/plan-calendar-edit/staff-visibility`                          | `plan-calendar-edit.staff-visibility`               | `plan-calendar.edit`              | Show or hide staff for a month              |
| POST   | `/plan-events`                                                  | `plan-events.store`                                 | `plan-calendar.edit`              | Add an event to a day                       |
| PUT    | `/plan-events/{planEvent}`                                      | `plan-events.update`                                | `plan-calendar.edit`              | Show or hide original text                  |
| DELETE | `/plan-events/{planEvent}`                                      | `plan-events.destroy`                               | `plan-calendar.edit`              | Remove a manual event                       |
| PUT    | `/plan-events/{planEvent}/assignments`                          | `plan-events.assignments`                           | `plan-calendar.edit`              | Assign operators and engineers              |
| PUT    | `/plan-events/{planEvent}/objects/order`                        | `plan-events.objects.order`                         | `plan-calendar.edit`              | Reorder objects                             |
| POST   | `/plan-event-objects`                                           | `plan-event-objects.store`                          | `plan-calendar.edit`              | Add an object                               |
| PUT    | `/plan-event-objects/{planEventObject}`                         | `plan-event-objects.update`                         | `plan-calendar.edit`              | Change an object                            |
| DELETE | `/plan-event-objects/{planEventObject}`                         | `plan-event-objects.destroy`                        | `plan-calendar.edit`              | Remove an object                            |
| GET    | `/plan-categories`                                              | `plan-categories.index`                             | `plan-categories.manage`          | List categories                             |
| POST   | `/plan-categories`                                              | `plan-categories.store`                             | `plan-categories.manage`          | Create a category                           |
| PUT    | `/plan-categories/{planEventCategory}`                          | `plan-categories.update`                            | `plan-categories.manage`          | Update a category                           |
| DELETE | `/plan-categories/{planEventCategory}`                          | `plan-categories.destroy`                           | `plan-categories.manage`          | Delete an unused category                   |
| GET    | `/plan-import`                                                  | `plan-import.index`                                 | `plan-import.manage`              | Imports and rows                            |
| POST   | `/plan-import`                                                  | `plan-import.store`                                 | `plan-import.manage`              | Save an import                              |
| POST   | `/plan-import/tabs`                                             | `plan-import.tabs`                                  | `plan-import.manage`              | List tabs of a spreadsheet (JSON)           |
| PUT    | `/plan-import/{googleSheetImportSetting}`                       | `plan-import.update`                                | `plan-import.manage`              | Update an import                            |
| DELETE | `/plan-import/{googleSheetImportSetting}`                       | `plan-import.destroy`                               | `plan-import.manage`              | Delete an import                            |
| POST   | `/plan-import/{googleSheetImportSetting}/run`                   | `plan-import.run`                                   | `plan-import.manage`              | Run an import now                           |
| POST   | `/plan-import/{googleSheetImportSetting}/changes/accept`        | `plan-import.changes.accept-all`                    | `plan-import.manage`              | Accept all pending changes                  |
| POST   | `/plan-import/changes/{googleSheetImport}/accept`               | `plan-import.changes.accept`                        | `plan-import.manage`              | Accept the changes of one row               |
| GET    | `/email-notifications?state=&page=`                             | `email-notifications.index`                         | `email-notifications.manage`      | Notification log and settings               |
| PUT    | `/email-notifications/actions/{emailNotificationActionSetting}` | `email-notifications.actions.update`                | `email-notifications.manage`      | Save the settings of one notification       |
| POST   | `/email-notifications/send-pending`                             | `email-notifications.send-pending`                  | `email-notifications.manage`      | Send every waiting notification             |
| POST   | `/email-notifications/send-failed`                              | `email-notifications.send-failed`                   | `email-notifications.manage`      | Send every failed notification again        |
| POST   | `/email-notifications/{emailNotificationLog}/send`              | `email-notifications.send`                          | `email-notifications.manage`      | Send or resend one notification             |
| DELETE | `/email-notifications/{emailNotificationLog}`                   | `email-notifications.destroy`                       | `email-notifications.manage`      | Delete a log row                            |
| GET    | `/accounts`                                                     | `accounts.index`                                    | `accounts.manage`                 | List accounts                               |
| POST   | `/accounts`                                                     | `accounts.store`                                    | `accounts.manage`                 | Create an account                           |
| PUT    | `/accounts/{account}`                                           | `accounts.update`                                   | `accounts.manage`                 | Update an account                           |
| DELETE | `/accounts/{account}`                                           | `accounts.destroy`                                  | `accounts.manage`                 | Delete an account                           |
| PUT    | `/accounts/{account}/password`                                  | `accounts.password.update`                          | `accounts.manage`                 | Reset a password                            |
| PUT    | `/accounts/{account}/status`                                    | `accounts.status.update`                            | `accounts.manage`                 | Enable or disable an account                |
| PUT    | `/permission-groups/{permissionGroup}/notification-permissions` | `permission-groups.notification-permissions.update` | `accounts.manage`                 | Set the notification permissions of a group |

## Endpoints in detail

### Authentication

#### `POST /login`

| Field      | Type    | Rules           |
| ---------- | ------- | --------------- |
| `email`    | string  | required, email |
| `password` | string  | required        |
| `remember` | boolean | optional        |

Redirects to the intended URL, else `/`. Wrong credentials: error on `email`. Too many attempts: error on `email` with the seconds left.

#### `POST /logout`

No body. Redirects to `/`.

### Profile

Every signed-in user can change their own account on the home page (`/`), no permission is needed.

#### `PUT /profile`

| Field          | Rules                                                     |
| -------------- | --------------------------------------------------------- |
| `name`         | required, string, max 255                                 |
| `surname`      | required, string, max 255                                 |
| `email`        | required, email, max 255, unique among the other accounts |
| `phone`        | optional, string, max 255                                 |
| `color_scheme` | required, `light`, `dark` or `system`                     |
| `locale`       | required, `cs` or `en`                                    |

Updates the signed-in user only. The permission group and permissions cannot be changed here. The saved `color_scheme` is the permanent theme of the user; saving the profile also clears the session toggle of `PUT /color-scheme`.

#### `PUT /color-scheme`

| Field          | Rules                       |
| -------------- | --------------------------- |
| `color_scheme` | required, `light` or `dark` |

The quick theme toggle of the app bar (desktop) and the drawer (mobile). Stores the choice in the session (`color_scheme`), not in the database, and redirects back. `system` is not accepted here, it can only be saved with `PUT /profile`. The active scheme is the session value, else the saved `users.color_scheme`; guests always get `light`.

Every Inertia response shares `color_scheme` (the saved value) and `active_color_scheme` (the one in use); both are `light` for guests. The server writes the active scheme to `data-mui-color-scheme` on `<html>` before the first paint, so there is no flash; `system` follows the device setting with a small inline script.

#### `PUT /profile/password`

| Field              | Rules                                                                 |
| ------------------ | --------------------------------------------------------------------- |
| `current_password` | required, must match the current password                             |
| `password`         | required, confirmed (`password_confirmation`), `Password::defaults()` |

Rotates the remember token and signs the user out of the other sessions (database session driver), the current session stays.

### Calendar

#### `GET /calendar?month=YYYY-MM`

Props: `month`, `monthLabel`, `previousMonth`, `nextMonth`, `currentMonth`, `weekdays[]` (Monday first), `weeks[][]` of `{ date, day, isCurrentMonth, isToday, categories[], hasAssignedEvent, isReadyToWork }`. An invalid `month` returns a validation error.

`categories[]` (each `{ id, label, background_color, font_color }` once per day) and `hasAssignedEvent` describe only the events of the signed-in user. On a day whose month has its staff hidden in the plan calendar view ("Show operators and engineers in view" off, or no setting), `categories` is empty and `hasAssignedEvent` is `false`, so the calendar never reveals an assignment the plan calendar view hides. `isReadyToWork` does not depend on the staff visibility.

### Plan calendar

#### `GET /plan-calendar-view?month=YYYY-MM` and `GET /plan-calendar-edit?month=YYYY-MM`

Props:

| Prop                                                                         | Description                                                                                                                                                                                    |
| ---------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `month`, `monthLabel`, `previousMonth`, `nextMonth`, `currentMonth`, `today` | Navigation; `today` is the server's current date (`Y-m-d`) and decides which days the "Ready to work" checkbox is enabled for (`day.date >= today`)                                            |
| `staffVisible`                                                               | Whether the month's staff is shown in the view                                                                                                                                                 |
| `days[]`                                                                     | `date`, `day`, `weekday`, `isWeekend`, `isToday`, `availableUserIds[]` (first selector first), `myEventNames[]`, `events[]`                                                                    |
| `days[].events[]`                                                            | `id`, `name`, `showOriginalText`, `originalTextChanged`, `awaitsChangeAcknowledgement`, `isImported`, `hasChanges`, `changedFields[]`, `changedName`, `assignments` (6 positions), `objects[]` |
| `days[].events[].objects[]`                                                  | `id`, `text`, `plan_event_category_id`, `category` (`{ id, label, background_color, font_color }`), in the saved order                                                                         |
| `staff[]`                                                                    | `{ id, name, surname }` of every user                                                                                                                                                          |
| `categories[]`                                                               | Edit page only: `{ id, label, background_color, font_color }`                                                                                                                                  |

In the view, `assignments` are all `null` unless the month is made visible. The edit page always includes them.

The view page also returns `eventsFilter` (`mine` or `all`, the choice of the user) and `eventsFilterFallback`. With `mine`, only the events where the user is an operator or an engineer are listed. When the user has no such event in the month, or the staff of the month is hidden, all events are listed, `eventsFilterFallback` is `true` and the choice stays `mine`. The edit page has no filter and always lists all events.

`days[].myEventNames` (view page) lists the names of the events of that day the signed-in user is assigned to as operator or engineer, whatever the events filter is, but only while the staff of the month is shown; it is empty while the staff is hidden. It is computed for the viewer only and tells nothing about other users. The "Ready to work" confirmation dialog uses it. It is empty on the edit page.

`awaitsChangeAcknowledgement` is `true` only on the view page, only while the staff of the month is shown, only for a user assigned to the event, while `originalTextChanged` is `true` and that user has not confirmed the change yet. The page shows the orange row and the confirm button for such events only.

#### `POST /plan-events/{planEvent}/change-acknowledgement`

No body. The logged-in user confirms that they know about the accepted change of the event. `403` when the user holds none of the six positions of the event; an event whose `original_text_changed` is `false` is ignored. Other users' confirmations and `original_text_changed` are untouched.

#### `PUT /plan-calendar-view/availability`

| Field       | Rules                                                 |
| ----------- | ----------------------------------------------------- |
| `date`      | required, `Y-m-d`, today or later (the server's date) |
| `available` | required, boolean (`true` selects, `false` clears)    |

Affects only the logged-in user. Re-selecting a selected day keeps its original timestamp. Days before today, in the current or in a past month, are rejected (`422`, `date`), also when clearing.

Clearing a day (`available = false`) runs in one transaction: the availability is deleted and the user's operator and engineer positions on the plan events of that date are emptied (other dates and other users' positions are untouched). Only when the day was really selected: a repeated clear changes nothing. After the commit the `plan_availability_removed` notification is created for every receiver (by default the Planners and Administrators, the user who cleared the day included), but only when the user was removed from at least one event; the response then flashes `success` ("You were removed from the day and the planners were notified."). A day without an event is only cleared and sends nothing.

#### `PUT /plan-calendar-view/events-filter`

| Field           | Rules                     |
| --------------- | ------------------------- |
| `events_filter` | required, `mine` or `all` |

Stores the choice in the session (`plan_calendar_events_filter`), not in the database, and redirects back. It survives reloads and month changes and ends with the session (logout). Without a valid value in the session the default of the permission group applies: `all` for Administrators and Planners, `mine` for Viewers, any other group and users without a group.

#### `GET /plan-calendar-view/export/xlsx?month=YYYY-MM` and `GET /plan-calendar-view/export/pdf?month=YYYY-MM`

Download the plan of the month as a file. Requires `plan-calendar.view`. `month` is optional (`Y-m`, default: the current month); an invalid value returns `422`.

All events of the month are exported, the "My events / All events" choice is ignored. Columns: Date, Category, Event, Objects, Operators, Technics (the engineers); one row per event in plan order. Operators and Technics are empty while the staff of the month is hidden, like on the page. The XLSX has one sheet with dates formatted `dd.mm.yyyy`; the PDF is A4 landscape in DejaVu Sans, so Czech characters print correctly. Headings are English. File names are `plan-calendar-YYYY-MM.xlsx` and `.pdf`.

The response is a file download (`Content-Disposition: attachment`), not an Inertia page, so the page opens it with a plain link (works on phones and tablets). The export menu says "Exports all events of the month".

#### `PUT /plan-calendar-edit/staff-visibility`

| Field     | Rules             |
| --------- | ----------------- |
| `month`   | required, `Y-m`   |
| `visible` | required, boolean |

Switching a hidden month to visible marks every event of the month with `original_text_changed` as acknowledged by the users assigned to it at that moment (`plan_event_change_acknowledgements`), in the same transaction. Changes accepted while the month was hidden are therefore never flagged in the view, and no email is sent for them. Saving a month that is already visible, or hiding it, acknowledges nothing.

### Plan events

#### `POST /plan-events`

`date` (required, `Y-m-d`). Creates an event without name and import.

#### `PUT /plan-events/{planEvent}`

`show_original_text` (required, boolean). Also sets `original_text_changed = false` and forgets the confirmations of the assigned users.

#### `DELETE /plan-events/{planEvent}`

Deletes a manual event and its objects. Imported events: `403` _An imported event cannot be removed._

#### `PUT /plan-events/{planEvent}/assignments`

All six keys must be present: `operator_1..3`, `engineer_1..3`, each a user id or `null`.

```json
{
    "operator_1": "0b0c7a8e-2f64-4c43-9a3b-2d6c4b2f8e11",
    "operator_2": null,
    "operator_3": null,
    "engineer_1": "5d1d7f36-9c3e-4f07-8f86-5a1c2e9b7a42",
    "engineer_2": null,
    "engineer_3": null
}
```

Errors (keyed by the position):

- _A user can be assigned to only one position of an event._
- _This user is already assigned to another event on the same day._
- _Select the previous position first._

#### `PUT /plan-events/{planEvent}/objects/order`

`objects`: array of every object id of the event, each exactly once, in the new order.

#### `POST /plan-event-objects`, `PUT /plan-event-objects/{planEventObject}`

| Field                    | Rules                                             |
| ------------------------ | ------------------------------------------------- |
| `plan_event_id`          | required on create, must exist, ignored on update |
| `plan_event_category_id` | required, must exist                              |
| `text`                   | required, max 255                                 |

New objects are appended after the existing ones. `DELETE /plan-event-objects/{planEventObject}` removes one.

### Plan categories

#### `GET /plan-categories`

Props: `categories[]` of `{ id, label, background_color, font_color, objectsCount }`, ordered by label.

#### `POST /plan-categories`, `PUT /plan-categories/{planEventCategory}`

| Field              | Rules                                                  |
| ------------------ | ------------------------------------------------------ |
| `label`            | required, max 100, unique (an update may keep its own) |
| `background_color` | required, `#RRGGBB`                                    |
| `font_color`       | required, `#RRGGBB`                                    |

#### `DELETE /plan-categories/{planEventCategory}`

Validation error keyed `category` while objects use the category: _Category X is used by N objects. Remove or change them first._

### Google Sheets import

#### `GET /plan-import?import={id}`

Props: `imports[]` (settings without the API key, with `hasApiKey` and `changedCount`), `selectedId`, `rows[]` of the selected import (with `changed_fields` and `hasChanges`) and `defaults`.

#### `POST /plan-import/tabs`

The only JSON endpoint.

Request:

```json
{
    "spreadsheet_id": "https://docs.google.com/spreadsheets/d/1AbC.../edit",
    "api_key": "AIza...",
    "import_id": null
}
```

Response `200`:

```json
{ "sheet_names": ["Listopad 2026", "Prosinec 2026"] }
```

`api_key` falls back to the key of `import_id`, then to `GOOGLE_SHEETS_API_KEY`. Google errors come back as `422` with a message on `sheet`.

#### `POST /plan-import`, `PUT /plan-import/{googleSheetImportSetting}`

| Field             | Rules                                                          |
| ----------------- | -------------------------------------------------------------- |
| `api_key`         | required only when no saved or default key exists, max 255     |
| `spreadsheet_id`  | required, `[A-Za-z0-9_-]+` (a pasted URL is reduced to the id) |
| `sheet_name`      | required, must be a tab of the spreadsheet                     |
| `first_row`       | required, 1 to 10000                                           |
| `last_row`        | required, `>= first_row`, max 10000                            |
| `year`            | required, 2000 to 2100                                         |
| `auto_import`     | optional, boolean                                              |
| `cron_expression` | required, valid cron, max 100                                  |

The connection and tab are verified against Google before saving. The key that was used (submitted, else the saved one, else `GOOGLE_SHEETS_API_KEY`) is stored encrypted with the import. Redirects to `/plan-import?import={id}`.

#### `DELETE /plan-import/{googleSheetImportSetting}`

Deletes the setting only; imported rows and plan events are kept. Redirects to `/plan-import`.

#### `POST /plan-import/{googleSheetImportSetting}/run`

Runs the import and redirects to `/plan-import?import={id}`. Flash `success`: `Import finished: N new, N changed, N unchanged.` Flash `warning`: `Skipped rows without a valid or unique date: 17, 18.` (only when rows were skipped). Failures return a validation error keyed `sheet` and mark the import `failed`. Every run also creates the email notification of the Google Sheets import, see [email-notifications](flows/email-notifications.md).

#### `POST /plan-import/changes/{googleSheetImport}/accept` and `POST /plan-import/{googleSheetImportSetting}/changes/accept`

No body. Accept the pending changes of one row, or of every row of the import, and redirect back. Flash `success`: `Changes of YYYY-MM-DD were accepted.` or `Accepted changes of N rows.` See [accept-import-changes](flows/accept-import-changes.md).

### Email notifications

#### `GET /email-notifications?state=all|sent|failed|pending&page=1`

Inertia page `email-notifications`. An unknown `state` means `all`.

| Prop               | Description                                                                                                                                                                                                |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `notifications[]`  | 20 log rows per page, newest first: `id`, `action`, `receiver_email`, `subject`, `body`, `language`, `state` (`sent`, `failed` or `pending`), `attempts`, `error_message`, `created_at`, `last_attempt_at` |
| `pagination`       | `{ page, perPage, total }`                                                                                                                                                                                 |
| `state`            | The applied filter: `all`, `sent`, `failed` or `pending`                                                                                                                                                   |
| `counts`           | `{ sent, failed, pending }` over the whole log                                                                                                                                                             |
| `actionSettings[]` | One per notification: `id`, `action`, `label`, `background_color`, `font_color`, `send_mode`, `language`, `batch_interval_minutes`, `last_batch_sent_at`, `receiver_permission`, `is_enabled`              |
| `options`          | `{ sendModes[], languages[], permissions[] }`, the values accepted by the settings form                                                                                                                    |

#### `PUT /email-notifications/actions/{emailNotificationActionSetting}`

| Field                            | Rules                             |
| -------------------------------- | --------------------------------- |
| `label`                          | required, string, max 100         |
| `background_color`, `font_color` | required, hex color `#rrggbb`     |
| `send_mode`                      | required, `immediate` or `batch`  |
| `language`                       | required, `en` or `cs`            |
| `batch_interval_minutes`         | required, integer 1 to 1440       |
| `receiver_permission`            | required, a value of `Permission` |
| `is_enabled`                     | required, boolean                 |

#### `POST /email-notifications/{emailNotificationLog}/send`, `POST /email-notifications/send-pending`, `POST /email-notifications/send-failed`

No body. Send one row, every waiting row or every failed row again. Flash `success` with the result, or `warning` when a single send fails or the row was already sent.

#### `DELETE /email-notifications/{emailNotificationLog}`

Deletes a log row. See [email-notifications](flows/email-notifications.md).

### Accounts

#### `GET /accounts`

Props: `accounts[]` of `{ id, name, surname, email, phone, permission_group_id, permission_group, notification_permissions, is_enabled, isCurrentUser }`, `permissionGroups[]` of `{ id, name, notification_permissions }` and `notificationPermissions[]` of `{ value, label }`. `notification_permissions` lists the `*.notification` permissions set on the account or group itself.

#### `POST /accounts`

| Field                 | Rules                                                                                                                                |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `name`, `surname`     | required, max 255                                                                                                                    |
| `email`               | required, email, max 255, unique                                                                                                     |
| `phone`               | optional, max 255                                                                                                                    |
| `permission_group_id` | optional, must exist                                                                                                                 |
| `permissions`         | optional list of notification permissions (values ending with `.notification`) set on the account, no duplicates. Missing means none |
| `locale`              | optional, `cs` (default) or `en`                                                                                                     |
| `password`            | required, confirmed (`password_confirmation`), `Password::defaults()`                                                                |

`Password::defaults()` is Laravel's default (at least 8 characters) outside production. In production it requires at least 8 characters with mixed case, letters and numbers (`AppServiceProvider`).

#### `PUT /accounts/{account}`

Same fields without the password. `email` stays unique among the other accounts. A missing `permissions` removes the account's own notification permissions.

#### `PUT /permission-groups/{permissionGroup}/notification-permissions`

| Field         | Rules                                                                                         |
| ------------- | --------------------------------------------------------------------------------------------- |
| `permissions` | list of notification permissions, no duplicates. Missing or empty removes them from the group |

Replaces only the notification permissions of the group, its other permissions stay. A user with the permission both on the account and in the group receives one notification.

#### `PUT /accounts/{account}/password`

`password` and `password_confirmation`. Signs the account out of its other sessions (database session driver).

#### `PUT /accounts/{account}/status`

`is_enabled` (required, boolean). A disabled account cannot sign in. Disabling rotates the remember token and deletes every session of the account (database session driver); a session kept by another driver is ended on its next request by the `EnsureAccountIsEnabled` middleware. `403` when disabling your own account.

#### `DELETE /accounts/{account}`

`403` when deleting your own account or an enabled account (disable it first).

### Reports

Every signed-in user can report a bug or request a feature on `/reports`. No permission is needed, except where noted.

#### `GET /reports`

Props: `canManageReports` and `reports[]` of `{ id, kind, title, description, author, status, position, isOwn, canDelete }` in priority order (`position`, then creation time). `admin_notes` is added only for a user with `reports.manage`.

#### `POST /reports`, `PUT /reports/{report}`

| Field         | Rules                                                                                      |
| ------------- | ------------------------------------------------------------------------------------------ |
| `kind`        | required, `bug` or `feature`                                                               |
| `title`       | required, max 255                                                                          |
| `description` | required, max 10000                                                                        |
| `status`      | update only, with `reports.manage`: `todo`, `in_progress`, `waiting`, `done` or `rejected` |
| `admin_notes` | update only, with `reports.manage` and only together with `status`: optional, max 10000    |

A new report starts as `todo` at the end of the list; a posted `status`, `position`, `admin_notes` or `user_id` is ignored. An update of another user's report is `403` without `reports.manage`.

#### `PUT /reports/order`

Requires `reports.manage`. `reports`: every report id exactly once, in the new order. A report created or deleted by somebody else since the page was loaded makes the request fail with a validation error keyed `reports`.

#### `DELETE /reports/{report}`

The author may delete their own report, a member of the Administrators group any report (checked by group name, not by `reports.manage`). Otherwise `403`.

## Console interface

Not HTTP, but part of the integration surface:

| Command                                          | Description                                                                                                                                                                      |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `php artisan google-sheet:import`                | Runs every automatic import that is due now. Exits with a non-zero code when an import fails                                                                                     |
| `php artisan google-sheet:import {id}`           | Runs one saved import now. Exits with a non-zero code when the id does not exist or the import fails                                                                             |
| `php artisan email-notifications:send [--force]` | Sends the waiting email notifications. Immediate notifications are always sent, batch notifications only when their interval has passed, unless `--force`. Always exits with `0` |
| `php artisan schedule:run`                       | Runs the scheduler (needed once a minute in production)                                                                                                                          |

## External API used

| Service              | Calls                                                                                                                                                                                                                        |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Google Sheets API v4 | `GET /spreadsheets/{id}?fields=sheets.properties.title` (tabs), `GET /spreadsheets/{id}/values/{range}` (rows). API key in `X-Goog-Api-Key`, 3 s connect and 10 s total timeout, two retries on network errors, 5xx and 429. |

## Related flows

- [Google Sheets import](flows/google-sheets-import.md)
- [Accept changes between imports](flows/accept-import-changes.md)
- [Email notifications](flows/email-notifications.md)
- [Create a user](flows/create-user.md)
- [Create categories](flows/create-categories.md)
- [Assign an event to a user](flows/assign-event-to-user.md)
