# Responsive Design Plan (React UI)

Status: **implemented**. All phases of this plan are done; see the Verification section for how it is checked (feature tests, browser tests and the CI `browser` job). The XLSX and PDF export has no automated tests and needs a manual check on real phones and tablets.

Deviations from the plan: the monthly list has no "No events" rows (the calendar page has no events data and `ViewCalendar` is a different permission from `ViewPlanCalendar`); the export has no "Description" column (events only have a name, the sheet comment is import-only data); UI texts are English only (there is no UI translation).

Stack: Laravel 13, Inertia React 19, MUI 9, TypeScript, Vite, Wayfinder, Pest. Styling is MUI (`sx`, `styled()`, theme overrides). There is no Tailwind.

## 1. Goal

The whole UI must be readable and fully usable on **phones and tablets, in portrait and landscape**, and on desktop. The plan calendar is the main workflow, so it is done first. The plan also adds a few related features that you requested (filter, "Ready to work" rules, notification, theme setting, export).

## 2. Decisions

### 2.1 General

- Devices: phones, tablets and desktop, portrait and landscape. **Minimum width 360px** (smallest test viewport 360x640).
- Phone landscape is wide but short (about 640-930 x 360-430), so layouts must also work with a small height.
- **MUI is the framework for everything.** Own components are thin wrappers around MUI, customised through the theme, `sx` or `styled()`, and live in `resources/js/components`. No other UI library. The default MUI theme stays (no custom palette, shape or typography). Theme changes are functional only (breakpoints, responsive type sizes, touch targets, dialog defaults, light/dark).
- `@mui/x-data-grid` (community, free) is allowed but optional. It may be used for a larger admin table where it clearly helps. It is not used for the plan calendar rows, the monthly calendar or the three-part row.
- Every action works on phone, tablet and desktop. Nothing becomes read-only on small screens.
- All information stays visible. Nothing is hidden on small screens.
- Touch targets are 44-48px or larger.

### 2.2 Navigation

- A **fixed top app bar with a hamburger menu** on mobile. The drawer opens from the **left** and holds the nav items, the user's full name and permission group, the light/dark toggle and "Log out" (at the bottom, at least 48px tall). On mobile the bar itself shows only the hamburger and the page title.
- On desktop the horizontal nav stays (text buttons or `Tabs`), with the light/dark toggle in the app bar.
- Phone landscape uses a dense toolbar (48px or less). Content gets a toolbar-height offset, so the fixed bar never covers it.
- The drawer is used below `md` (900px) and also in phone landscape, which is wider than 900px (`(orientation: landscape) and (max-height: 500px)`).

### 2.3 Plan calendar (view and edit)

- **Three-part row**, only on the plan calendar view and edit pages (not on admin tables):
    1. Date and category
    2. Event name and description
    3. Operators and technics (staff)
- **Portrait (phone and tablet):** the three parts are stacked in one card per row, separated by a divider or subtle background.
- **Landscape (phone and tablet) and desktop:** the three parts sit **side by side**, no horizontal scroll. The date part is narrow, the event part takes the remaining width, the staff part is flexible and narrower than today's fixed 560px.
- One shared rule (media query `(orientation: landscape)` with a minimum width of about 600px, in a theme or hook) drives the view and the edit page.
- **Staff dropdowns stack in the row** (no dialog, no bottom sheet): operator and engineer selects are stacked, full width on phones, with labels. Native selects on touch devices.
- Edit page: all actions work on phone and tablet. Primary actions (save, add, delete) stay reachable (compact sticky action bar). Dialogs are full-screen on phones, with the focused field and the actions visible when the keyboard is open. Destructive actions keep the confirmation dialog.
- **Staff visibility stays.** The "Show operators and engineers in view" switch, `plan_month_settings` and `PlanMonthStaffVisibilityTest` are kept. The switch gets a shorter label on small screens and a wrapping header.

### 2.4 "My events / All events" filter (plan calendar view page only)

- A MUI `ToggleButtonGroup` in the month navigation actions. "My events" = events where the user is an operator or an engineer.
- **Default by permission group:** Viewers (and any other group or no group) start with "My events". Planners and Administrators start with "All events".
- A user's choice is kept in the **session** (not in the database) and survives reloads and month changes. After log out and log in it is back to the group default.
- **Fallback:** if "My events" is selected and the user has no events in the month (or staff is hidden for the month), the page shows all events with an info alert ("You have no events in this month. Showing all events."). The toggle still shows "My events", and the session choice is unchanged.
- The edit page, the monthly calendar and the export have no filter and always show all events.

### 2.5 "Ready to work"

- The checkbox is enabled for **today and every later day** (current and future months). Earlier days and past months are read-only. The server enforces it too.
- **Deselecting** opens a confirmation dialog (full-screen on phones). It names the date. If the user is assigned to events that day, it lists them and says the user will be removed from them and the planners and administrators will be notified.
- After confirming, in one transaction: the availability is deleted and the user's operator and engineer positions on the events of that date are cleared.
- **Notification** (email, by the existing notification system) to all users in the Planners and Administrators groups, including the person who deselected if they are in those groups. It contains the operator's name, the date and the event name(s), in English or Czech by the action setting.
- If the user had no event that day, the day is only deselected and **no notification is sent**.

### 2.6 Monthly calendar (`calendar.tsx`)

- **List view** on phones (both orientations) and on tablets in portrait. **7-column grid** on tablets in landscape and on desktop: `(min-width: 1000px) and (orientation: landscape)`.
- The list shows every day, empty days as compact one-line rows ("No events"). Today is highlighted and scrolled into view. All event information is shown.

### 2.7 Theme (light / dark / system)

- In the **"Edit profile" dialog** each user chooses Light, Dark or System. It is **saved in the database** (`users.color_scheme`, default `light`) and is the default after every login.
- A **light/dark-only toggle** in the app bar (desktop) and in the drawer (phones) changes the theme **for the current session only** (stored in the session, not the database). After log out and log in the theme is back to the database value.
- Saving "Edit profile" applies the saved theme at once and clears the session toggle.
- Guests (login page) always see light. The initial scheme is set on `<html>` by the server, so there is no flash of the wrong theme. MUI's own local storage of the mode must not override the server value.

### 2.8 Profile page (`welcome.tsx`)

- Modern design with MUI cards and dialogs: a profile card (avatar with initials, name, email, phone, permission group, "Edit profile") and a security card ("Change password"). "Edit profile" and "Change password" open in dialogs, full-screen on phones. One column on phones and portrait tablets, two columns from landscape tablet up. The fixed `width: 400` is removed.

### 2.9 Export (plan calendar view page only)

- XLSX and PDF, one month per file, one row per event: date, category, event name, description, objects, operators and technics.
- Available to everyone who can open the plan calendar view page. Always **all events** of the month (no filter). Staff follows the page: when staff is hidden for the month the staff columns are empty for everyone. No "Ready to work" and no acknowledgement state in the file.
- Libraries (approved): `phpoffice/phpspreadsheet` and `barryvdh/laravel-dompdf`.
- **No automated tests for the export.** You test it manually.
- Not on the edit page or the monthly calendar.

### 2.10 Tests and CI

- Automated responsive checks with the **Pest browser plugin and Playwright** (approved). They cover everything except the export.
- They run in **GitHub Actions and block pull requests**.

## 3. Audit findings (what is wrong today)

- **Theme:** `app.tsx` only enables `colorSchemes: { dark: true }`. No breakpoints, type scaling or component defaults. No `useMediaQuery`. Page wrappers use `Box maxWidth ... p: 2`. The viewport meta tag is correct.
- **Navigation (`app-layout.tsx`):** up to 8 buttons wrap into many rows on phones. No drawer. The long user label overflows. The app bar is `position="static"`.
- **Plan calendar:** `plan-staff-grid.tsx` uses a fixed `staffColumnWidth = 560` and `repeat(3, ...)` plus an `80px` label column. `plan-day-row.tsx` uses `64px 36px minmax(0,1fr)`. `plan-calendar-view.tsx` has a fixed `150px` "Ready to work" label and a checkbox that is disabled unless the month is a following month. `plan-month-navigation.tsx` has a `minWidth: 180` title and a long switch label that overflows under 400px. `plan-calendar-edit.tsx` reuses the 560px layout. Small `Checkbox`/`Switch` are below touch size.
- **Monthly calendar:** 7 columns with `minHeight: 96`, about 50px per cell on phones. No short weekday names.
- **Tables:** `accounts` (2), `email-notifications` (7 columns, pagination), `plan-categories` (6), `plan-import` (7 plus a dynamic preview). All only scroll horizontally. Action cells hold 3-4 icon buttons.
- **Headers and dialogs:** page headers are `Stack direction="row"` with no `xs` fallback. No dialog is full-screen on phones. Row fields squeeze in `plan-categories` and `email-notifications`. `plan-import` uses `minWidth: 280/120`. `welcome.tsx` uses `width: 400` and dialog parts outside a `Dialog`.
- **Other:** `ActionSettingsList` items overlap on narrow screens. `login.tsx` has a large `pt: 8`.

## 4. Implementation plan

Order: foundation, then the plan calendar (the main workflow), then the rest. Each phase ends with the checks in section 6 for the pages it touched.

### Phase 0 - Setup

- Install (approved): `phpoffice/phpspreadsheet` and `barryvdh/laravel-dompdf` (Composer), `pestphp/pest-plugin-browser` (Composer, dev) and Playwright with Chromium. Check the versions support PHP 8.3+, Laravel 13 and Pest 5 first, and report the installed versions.
- Add `@mui/x-data-grid` only if a table needs it (Phase 6).

### Phase 1 - Foundation and navigation

- Theme (`app.tsx`): responsive type sizes, `MuiDialog` full-screen below `sm`, touch-target minimums with `@media (pointer: coarse)`, compact `MuiTableCell` padding on `xs`, both color schemes.
- Shared MUI wrappers in `resources/js/components`: `PageContainer`, `PageHeader`, `ResponsiveDialog`, `ConfirmDialog` (generalised from `ConfirmDeleteDialog`), and hooks for the orientation rule and the calendar grid rule.
- `app-layout.tsx`: fixed top app bar, hamburger, left drawer (nav items, user, theme toggle, "Log out"), dense toolbar in phone landscape, content offset.

### Phase 2 - Plan calendar view

- Three-part row (portrait stacked, landscape side by side) in `plan-day-row.tsx` and `plan-staff-grid.tsx` (replace the fixed 560px), responsive `plan-month-navigation.tsx` (shorter switch label, wrapping actions).
- **Filter:** `PlanCalendarEventsFilter` enum, a session-backed route and controller (`PUT /plan-calendar-view/events-filter`), a form request, `PlanCalendarBuilder::month` server-side filtering with the fallback flag, a `User` method for the group default (group names in one shared place), toggle and info alert in `plan-calendar-view.tsx`.
- **"Ready to work":** per-day enabled state (today and later), `UpdatePlanAvailabilityRequest` rule (today or later), the deselect confirmation dialog, a service that deletes the availability and clears the user's assignments in one transaction, then the notification.
- **Notification:** `EmailNotificationAction::PlanAvailabilityRemoved`, a new receiver permission (for example `planAvailabilityRemoved.notification`) added to `Permission::notifications()` and to the Planners and Administrators groups (seeder, factory states and a data migration for existing data), `EmailNotifier::notifyPlanAvailabilityRemoved(...)`, English and Czech translations.
- **Export:** two routes (`plan-calendar-view.export.xlsx`, `.pdf`) with `can:ViewPlanCalendar`, a form request for the month, thin controllers, `PlanCalendarXlsxExporter` and `PlanCalendarPdfExporter` in `app/Services` that reuse `PlanCalendarBuilder` (all events, staff as shown), an "Export" menu (XLSX, PDF) in the month actions with the helper text "Exports all events of the month". PDF is A4 landscape with a diacritics-safe font (for example DejaVu Sans). Files are named `plan-calendar-YYYY-MM.xlsx` and `.pdf`.

### Phase 3 - Plan calendar edit

- `EventEditor`, `StaffAssignments`, `AssignedDaysSummary` and `ObjectDialog` use the same three-part rule. Stacked staff selects, 44-48px controls, compact sticky action bar, full-screen dialogs.
- Header: the staff visibility switch stays with a responsive label and wrapping layout. No filter toggle and no export here.

### Phase 4 - Monthly calendar

- List view or 7-column grid by the `(min-width: 1000px) and (orientation: landscape)` rule, same data and month navigation, short weekday labels, every day in the list.

### Phase 5 - Theme setting and profile page

- Migration: `users.color_scheme` (string, default `light`). Enum `ColorScheme` (`Light`, `Dark`, `System`), cast on `User`, validation in `UpdateProfileRequest`.
- Session toggle route (`PUT /color-scheme`, accepts `light` and `dark`, session only). `ProfileController::update` saves the database value and clears the session toggle. `HandleInertiaRequests` shares the saved value and the active value. `app.blade.php` sets the initial scheme. `app.tsx` applies the active scheme (light for guests).
- Redesign `welcome.tsx` (cards and dialogs, "Theme" control in "Edit profile"), keep `FlashSnackbar`.

### Phase 6 - Admin pages

- `accounts`, `email-notifications`, `plan-categories`, `plan-import`: on phones each table row becomes a MUI card showing every column as labelled pairs with the actions at the bottom (a shared responsive table component). In landscape and on desktop they stay normal tables with a `minWidth` and compact padding. Action buttons collapse into a "more" menu on `xs`. `@mui/x-data-grid` only where it clearly helps.
- Page headers use `PageHeader`. Dialog forms stack on `xs`, `plan-import` loses its fixed `minWidth` values, `ActionSettingsList` gets a stacked layout, `TablePagination` hides rows-per-page on `xs`. `login.tsx` gets smaller top spacing.

### Phase 7 - Polish

- Touch targets of `Switch` and `Checkbox`, text truncation, Snackbar offset, `Chip` wrapping, contrast in light and dark mode on every page, short phone-landscape paddings, 200% zoom without horizontal overflow, `prefers-reduced-motion` respected.

## 5. Backend change list

| Area         | Change                                                                                                                                                                                                                   |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Database     | Migration `users.color_scheme` (default `light`). Data migration adding the new notification permission to the Planners and Administrators groups.                                                                       |
| Enums        | `ColorScheme`, `PlanCalendarEventsFilter`, new `EmailNotificationAction` case, new `Permission` case (notification), a shared place for permission group names.                                                          |
| Routes       | `PUT /plan-calendar-view/events-filter`, `PUT /color-scheme`, `GET /plan-calendar-view/export/xlsx`, `GET /plan-calendar-view/export/pdf`.                                                                               |
| Requests     | Events filter, color scheme, export month. Changes to `UpdateProfileRequest` and `UpdatePlanAvailabilityRequest`.                                                                                                        |
| Services     | Availability deselect service, `PlanCalendarBuilder` filter, `EmailNotifier::notifyPlanAvailabilityRemoved`, two exporters.                                                                                              |
| Models       | `User` (`color_scheme`, default events filter).                                                                                                                                                                          |
| Shared props | `color_scheme`, `active_color_scheme`, `eventsFilter`, `eventsFilterFallback`.                                                                                                                                           |
| Translations | `lang/en` and `lang/cs` email notification strings.                                                                                                                                                                      |
| Docs         | Update the README, `docs/API.md`, `docs/openapi.yaml`, `docs/flows/email-notifications.md` and `docs/flows/assign-event-to-user.md` for the new permission, the availability rule, the filter, the theme and the export. |

## 6. Verification

**Manual (browser devtools)**

- Widths 360, 390, 414, 600, 768, 900, 1024, 1280 and 1600px. Phone portrait 360x640, 390x844, 430x932. Phone landscape 640x360, 844x390, 932x430. Tablet portrait 768x1024, 834x1194. Tablet landscape 1024x768, 1194x834.
- No horizontal page scroll, no small tap targets, all 9 pages, every dialog, plan view and edit with staff visible and hidden, light and dark.
- The export (XLSX and PDF) is checked by you manually on phone and tablet sizes.

**Automated**

- `npm run types:check` and `npm run check`, `vendor/bin/pint --dirty --format agent` after PHP edits, Larastan through `composer types:check`.
- **Pest feature tests** (use factories and the `PermissionGroupFactory` states):
    - Filter: default per group (Viewers "My events", Planners and Administrators "All events", other group or no group "My events"), session choice overrides the default and survives reloads and month changes, reset after logout and login, invalid session value falls back, only own events, fallback when no events or staff hidden (no assignments revealed), the route validates and requires `ViewPlanCalendar`.
    - Availability: today and later days accepted, earlier days and past months rejected (existing tests are changed to the new rule, not deleted), deselect deletes the availability and clears the user's assignments on that date only, rollback on failure.
    - Notification: all Planners and Administrators receive it (including the actor), content has operator name, date and event name(s), none when the user had no event, none for repeated deselect or selecting, respects receiver permission, disabled action, language and send mode.
    - Theme: profile saves light, dark and system and rejects invalid values, the session toggle accepts only light and dark and leaves the database unchanged, the active value is the session value over the database value, reset after logout and login, saving the profile clears the session toggle, default is `light`.
    - No tests are written for the export.
- **Browser tests** (Pest browser plugin, Playwright Chromium, a separate group and a `composer test:browser` script): at the phone and tablet viewports in both orientations and in light and dark mode they check no horizontal overflow, the hamburger and drawer, the plan calendar three-part layout (stacked in portrait, side by side in landscape), the filter toggle, the "Ready to work" confirmation dialog (cancel keeps everything, confirm deselects), plan edit actions, the monthly calendar list or grid rule, the profile dialogs and the theme toggle. They do not cover the export.
- **GitHub Actions:** the existing workflow (`.github/workflows/tests.yml`) already runs `composer setup` (including `npm run build`) and `composer ci:check` on pull requests. Add a step that installs Chromium (`npx playwright install --with-deps chromium`, cached) and a step or job that runs `composer test:browser`. It blocks pull requests. If it is a separate job, mark it as a required status check in GitHub branch protection (a repository setting you set). Failed-test screenshots are uploaded as an artifact. Any new action is pinned by commit hash like the existing ones.

## 7. Assumptions (my defaults, tell me if you want a change)

These were not answered explicitly. I will use these defaults unless you say otherwise at approval:

1. **Admin tables on phones:** a card per row with all columns as labelled pairs, normal tables in landscape and on desktop.
2. **Dialogs:** all dialogs are full-screen on phones (compact padding in phone landscape).
3. **Export range:** one month per file (the month shown on the page).
4. **Accessibility:** touch targets of 44-48px, 200% zoom without horizontal overflow, reduced motion respected.
5. **Drawer breakpoint:** below `md` and in phone landscape (see 2.2).
6. **`@mui/x-data-grid`:** only added if a specific admin table clearly needs it.
7. **Group names:** the permission group rule uses the seeded names (`Administrators`, `Planners`, `Viewers`), kept in one shared place. If groups become editable later, the rule should move to a flag on the group.

## 8. Approval

Reply "approved" (and any changes to section 7) and I will start with Phase 0 and Phase 1, then continue in the order above. I will run the narrow tests after each phase and ask you to run the full suite at the end.
