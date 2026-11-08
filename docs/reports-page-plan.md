# Reports page plan

Status: **awaiting approval**. No application code until this plan is approved.

Stack: Laravel, Inertia React, MUI, Wayfinder, Pest. Follow existing pages (`accounts`, `plan-categories`) and the native drag reorder on the plan calendar. No new frontend library. No policy classes. `.ai/rules` is not in this repo.

## 1. Goal

Signed-in users can report a bug or request a feature. Reports are stored in the database.

- **Viewer** and **Planner** (and every other signed-in user) can create a report and edit their own report text.
- **Administrator** can set priority by drag and drop, write notes on a report, and set the workflow label: to do, in progress, waiting, done, rejected.
- Administrator notes are written only by an administrator. They are never visible to other users: the page does not render them, and the server does not send them to anyone without `reports.manage`.

"Waiting" is the label (the request spelled it "wainting").

## 2. Decisions

These are the defaults this plan will implement. Correct any of them before approval.

### 2.1 Who can see what

Every signed-in user, including a user with no permission group, sees one shared list:

- kind (bug or feature)
- title
- the reporter's description
- author name
- workflow label
- priority order

Administrator notes are a separate field from the reporter's description. The reporter's description stays on the shared list. The notes are omitted from the Inertia payload unless the user has `reports.manage`. A Viewer, a Planner, or any other signed-in user cannot read them in the interface or in the page data.

A user edits only their own title, kind, and description. An administrator does not rewrite someone else's report text. An administrator can still create a report and edit their own report text, the same as any other signed-in user.

Nobody can delete a report in this version. The author can still edit their text after the status changes.

### 2.2 Priority and status

One ordered list for all reports, not a board with a column per status. Priority is a single sequence (`position`), the same idea as plan event objects. Status is a separate label on the row.

Only a user with `reports.manage` sees a drag handle and can reorder. Reorder uses the browser's native drag events, plus Alt+Arrow keys, then saves the full id list. No dnd-kit or other drag library.

New reports start as **to do** and are appended at the end of the list. The reporter cannot set status, priority, or notes. Posted values for those fields are ignored.

### 2.3 What a report contains

Required on create and on the author's edit:

- kind: bug or feature
- title
- description (the reporter's text)

Administrator-only:

- status
- notes (optional, may be empty; administrator-only)
- position

Out of scope: screenshots, comments, email notifications, and a separate admin-only navigation item. Admin actions stay on the same page.

### 2.4 Permission

Access is a permission string, not a check on the group name. That matches every other page.

Add `Permission::ManageReports = 'reports.manage'`.

- Create, list, and edit-own stay behind `auth` only.
- Reorder, status, and notes require `can:reports.manage`.
- A data migration appends `reports.manage` only to the **Administrators** group. Planners and Viewers do not get it.
- The accounts screen can assign only notification permissions, so a custom group cannot pick this up in the UI.

"Own report" is checked in the controller: `403` unless `user_id` is the signed-in user. There is no policies directory today, and this plan does not add one.

### 2.5 If the author account is deleted

The report is deleted with the user (`cascadeOnDelete`), the same as plan availability rows.

### 2.6 Language

Code, URLs, and route names stay English. Visible copy is added to `lang/cs.json` and `lang/en.json`.

| Key                               | Czech                 | English                          |
| --------------------------------- | --------------------- | -------------------------------- |
| `nav.reports`                     | Hlášení               | Reports                          |
| `reports.title`                   | Hlášení chyb a návrhů | Bug reports and feature requests |
| `enums.report_kind.bug`           | Chyba                 | Bug                              |
| `enums.report_kind.feature`       | Nová funkce           | Feature                          |
| `enums.report_status.todo`        | K vyřízení            | To do                            |
| `enums.report_status.in_progress` | Probíhá               | In progress                      |
| `enums.report_status.waiting`     | Čeká                  | Waiting                          |
| `enums.report_status.done`        | Hotovo                | Done                             |
| `enums.report_status.rejected`    | Zamítnuto             | Rejected                         |
| `reports.admin_notes`             | Poznámky              | Notes                            |
| `enums.permission.reports.manage` | Správa hlášení        | Manage reports                   |

The page is not named only "Chyba", because that word is already used for a failed import.

## 3. Backend

### 3.1 Table `reports`

Model `App\Models\Report`, factory `Database\Factories\ReportFactory`, UUID primary key, `HasUuids`, `HasFactory`.

| Column        | Type                                                                                    |
| ------------- | --------------------------------------------------------------------------------------- |
| `id`          | uuid                                                                                    |
| `user_id`     | foreignUuid, cascade on delete                                                          |
| `kind`        | string, cast to `ReportKind`                                                            |
| `title`       | string                                                                                  |
| `description` | text                                                                                    |
| `admin_notes` | text, nullable. Administrator notes. Never returned to a user without `reports.manage`. |
| `status`      | string, cast to `ReportStatus`, default `todo`                                          |
| `position`    | unsignedInteger, default `0`                                                            |
| timestamps    |                                                                                         |

Enums in `app/Enums/`:

- `ReportKind`: `Bug = 'bug'`, `Feature = 'feature'`
- `ReportStatus`: `Todo = 'todo'`, `InProgress = 'in_progress'`, `Waiting = 'waiting'`, `Done = 'done'`, `Rejected = 'rejected'`

Each enum has `label()` via `__("enums.report_kind.{$this->value}")` and `__("enums.report_status.{$this->value}")`.

Index query: `orderBy('position')->orderBy('created_at')->orderBy('id')`, with `user` eager-loaded. The controller maps rows to arrays. It does not pass models to Inertia. `admin_notes` is included only when `hasPermission(Permission::ManageReports)`. The page also receives `canManageReports`.

A new report uses `position = max(position) + 1` and `status = todo`.

### 3.2 Routes

Inside the existing `auth` group in `routes/web.php`:

| Method | Path                      | Name                   | Who                                                                |
| ------ | ------------------------- | ---------------------- | ------------------------------------------------------------------ |
| GET    | `/reports`                | `reports.index`        | any signed-in user                                                 |
| POST   | `/reports`                | `reports.store`        | any signed-in user                                                 |
| PUT    | `/reports/{report}`       | `reports.update`       | author only; kind, title, description                              |
| PUT    | `/reports/order`          | `reports.order`        | `reports.manage`; body `{ reports: uuid[] }` must be every id once |
| PUT    | `/reports/{report}/admin` | `reports.admin.update` | `reports.manage`; status and notes                                 |

`reports/order` is registered before `reports/{report}` so "order" is not treated as an id.

Reorder writes positions `0..n-1` in a transaction, matching plan event object reorder. Validation lives in form requests. Mutations `return back()` with `Inertia::flash('success', ...)`.

### 3.3 Permission wiring

- Add the case to `App\Enums\Permission`.
- Data migration appends it to existing Administrators rows (copy the plan-availability permission migration).
- Add the string to the permission union in `resources/js/types/auth.ts`.
- Add `reports.manage` to the administrator list asserted in `tests/Feature/PermissionTest.php`.

New factory-built administrators already receive `Permission::cases()`, so they get the new case without a factory change.

## 4. Frontend

Page `resources/js/pages/reports.tsx`. The shared `AppLayout` already wraps every page.

- Nav item in `navigationItems`, directly after Home, `permission: null`, label `nav.reports`, href from the Wayfinder reports route.
- `PageHeader`, create button, `ResponsiveDialog`, Inertia `<Form>` with Wayfinder `.form()` for create, own edit, and the admin update.
- `ResponsiveTable`: table on a wide screen, cards on a phone. Edit action only when the row is the current user's.
- When `canManageReports`: drag handle, status control, and a notes field. Save order with `router.put` and `preserveScroll: true`.
- When the user cannot manage reports: no drag handle, no status editor, and no notes field. The workflow label is still visible as text. Notes are not rendered for that user.

Wayfinder imports:

- mutations from `@/actions/App/Http/Controllers/ReportController`, `ReportOrderController`, and `ReportAdminController`
- the nav href from `@/routes/reports`

Wayfinder regenerates on `npm run dev` or `npm run build`. Generated action and route trees stay gitignored.

## 5. Tests

`tests/Feature/ReportTest.php` (Pest):

- Guests on index, store, update, order, and admin update redirect to login.
- Viewer, Planner, Administrator, a user with no group, and a group with no permissions can open the page and store a report.
- Viewer and Planner can update their own title, kind, and description, and receive 403 on someone else's report.
- Viewer and Planner receive 403 on order and on the admin update.
- Their index payload has no `admin_notes`.
- An administrator can reorder, set each status, and save notes, and the index payload includes `admin_notes`.
- Store ignores a posted status or notes.

Run `php artisan test --compact tests/Feature/ReportTest.php` and `vendor/bin/pint --dirty --format agent` on the PHP changes.

## 6. After approval

1. Migration, enums, model, factory, permission case, and data migration.
2. Form requests, controllers, routes.
3. React page, nav item, both language files, auth permission type.
4. Feature tests, Pint, and the report test file.
5. Browser check of create, own edit, a Viewer page that shows no notes field, and administrator drag, status, and notes on desktop and a narrow viewport.

No other pages change, except the permission list the administrator test already hardcodes and the navigation array.
