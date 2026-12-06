# Flow: Assign an event to a user

Planners staff every event with up to **3 operators** and **3 engineers**. To help them decide, staff first mark the days they have time to work, and the plan calendar shows those users per day (the first to select a day is listed first).

|           |                                                                                                                                                                                                                                        |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Actors    | Staff (mark availability), planners (assign), administrators (everything)                                                                                                                                                              |
| Pages     | `/plan-calendar-view`, `/plan-calendar-edit`                                                                                                                                                                                           |
| Endpoints | `PUT /plan-calendar-view/availability`, `PUT /plan-events/{planEvent}/assignments`, `PUT /plan-calendar-edit/staff-visibility`                                                                                                         |
| Code      | `PlanCalendarAvailabilityController`, `UpdatePlanAvailabilityRequest`, `PlanAvailabilityService`, `PlanEventAssignmentController`, `UpdatePlanEventAssignmentsRequest`, `PlanCalendarStaffVisibilityController`, `PlanCalendarBuilder` |
| Tables    | `plan_availabilities`, `plan_events`, `plan_month_settings`, `users`                                                                                                                                                                   |

## 1. End-to-end overview

```mermaid
flowchart TD
    subgraph Prepare
        I[Events exist<br/>imported from the sheet or added by hand]
        U[Users exist with accounts]
    end
    subgraph Staff
        S1[Staff open plan calendar view] --> S2[Select days they have time,<br/>today or later]
        S2 --> S3[(plan_availabilities<br/>created_at keeps the order)]
    end
    subgraph Planner
        P1[Planner opens plan calendar edit] --> P2[Sees per day who has time,<br/>first selector on top]
        P2 --> P3[Pick users for operator 1-3<br/>and engineer 1-3]
        P3 --> P4{Validation passes?}
        P4 -- no --> P5[Errors on the offending position] --> P3
        P4 -- yes --> P6[(plan_events assignment columns)]
        P6 --> P7[Optional: show staff for the month]
    end
    I --> P1
    U --> S1
    U --> P3
    S3 --> P2
    P7 --> V[Staff see who works on which event]
```

## 2. Step 1: staff mark the days they have time

```mermaid
sequenceDiagram
    autonumber
    actor U as Staff member
    participant UI as plan-calendar-view page
    participant C as PlanCalendarAvailabilityController
    participant R as UpdatePlanAvailabilityRequest
    participant S as PlanAvailabilityService
    participant DB as Database

    U->>UI: Click a day from today on
    UI->>R: PUT /plan-calendar-view/availability { date, available: true }
    R->>R: date is Y-m-d and today or later
    alt date before today
        R-->>UI: errors.date
    else valid
        R->>C: validated
        alt available = true
            C->>S: select(user, date)
            S->>DB: exists for (user, date)?
            Note over S,DB: Already selected: nothing changes,<br/>the original created_at (queue position) is kept
            S->>DB: otherwise INSERT plan_availability
        else available = false
            Note over UI: The page asks for a confirmation first (see below)
            C->>S: deselect(user, date)
            S->>DB: one transaction: DELETE the logged-in user's row for the date,<br/>if a row was deleted set the user's operator_1-3 and engineer_1-3<br/>of every plan event of the date to NULL
            S-->>S: after the commit and only if the user was removed from an event:<br/>EmailNotifier::notifyPlanAvailabilityRemoved()
        end
        C-->>UI: redirect back (flash success when the user was removed from events)
    end
```

Rules:

- Requires `plan-calendar.view`. A user always changes **only their own** days.
- Only **today and later days** can be changed (current and future months, by the server's date, for selecting and clearing). Earlier days and past months are read-only: the checkbox is disabled per day (`day.date >= today`, `today` comes from the server) and the request is rejected.
- One row per user and date (unique index). Deleting a user deletes their days.
- **Clearing a day asks for a confirmation** (a full-screen dialog on phones, nothing is sent before "Confirm"; "Cancel" leaves the day selected). It names the date. When the user is assigned to events of that day (`days[].myEventNames`, computed for the signed-in user only and empty while the staff of the month is hidden) it lists them and says that the user will be removed from them and that the planners and administrators will be notified. Without an event it only asks to confirm. Selecting a day needs no dialog.
- **Clearing a day removes the user from its events.** In one transaction the availability is deleted and the user's operator and engineer positions on the events of that date are emptied (other dates and other users are untouched). Nothing happens when the user has no availability on the day, so a repeated request changes and sends nothing.
- **Notification:** only when the user was removed from at least one event, the `plan_availability_removed` email (operator, date, event names) goes after the commit to every user with `planAvailabilityRemoved.notification` (Planners and Administrators by default, the user who cleared the day included), see [email-notifications.md](email-notifications.md). A day without an event only deletes the availability.
- The selection time is the queue: `PlanCalendarBuilder` orders `availableUserIds` by `created_at`, so the earliest selector is listed first.

## 3. Step 2: the planner assigns users to an event

```mermaid
sequenceDiagram
    autonumber
    actor P as Planner
    participant UI as plan-calendar-edit page
    participant MW as Middleware (auth, can:plan-calendar.edit)
    participant R as UpdatePlanEventAssignmentsRequest
    participant C as PlanEventAssignmentController
    participant DB as Database

    P->>UI: Open /plan-calendar-edit?month=2026-11
    UI->>MW: GET
    MW-->>UI: days[] with events and availableUserIds, categories[], staff[]
    P->>UI: Select users for the positions of one event
    UI->>MW: PUT /plan-events/{planEvent}/assignments<br/>operator_1..3, engineer_1..3 (null clears a position)
    MW->>R: validate
    R->>R: 1. all six keys present, each null or an existing user id
    R->>R: 2. no user twice within the event
    R->>DB: 3. is any chosen user on another event on the same date?
    R->>R: 4. positions filled in order (2 needs 1, 3 needs 2)
    alt any check fails
        R-->>UI: errors keyed by the position, e.g. engineer_2
    else all pass
        R->>C: validated
        C->>DB: UPDATE plan_events SET operator_1..3, engineer_1..3
        C-->>UI: redirect back
    end
```

### Validation (`UpdatePlanEventAssignmentsRequest`)

| Check                                                         | Error message                                                     |
| ------------------------------------------------------------- | ----------------------------------------------------------------- |
| Every position key must be sent (`present`), `null` clears it | validation "must be present"                                      |
| Value is a user id that exists                                | `exists:users,id`                                                 |
| A user can hold only one position of one event                | _A user can be assigned to only one position of an event._        |
| A user cannot be on two events of the same day                | _This user is already assigned to another event on the same day._ |
| Operators and engineers fill from the first position          | _Select the previous position first._                             |

The same user may work on events of **different** days, and may be freed for another event of the day by unassigning them first. The availability list is a hint only: assigning a user who did not select the day is allowed.

### Positions

| Group     | Columns                                  | Max |
| --------- | ---------------------------------------- | --- |
| Operators | `operator_1`, `operator_2`, `operator_3` | 3   |
| Engineers | `engineer_1`, `engineer_2`, `engineer_3` | 3   |

Each column is a foreign key to `users.id` with `nullOnDelete`: when a user account is deleted, their positions become empty.

> Do not confuse these with the `operator_1`, `operator_2`, `htl_1`, `htl_2` columns of `google_sheet_import`. Those are free text copied from the sheet and are not linked to accounts.

## 4. Step 3: who is allowed to see the staff

Operators and engineers are sensitive until the plan is final, so each month has a switch.

```mermaid
flowchart TD
    Q[Build month payload] --> M{revealStaff?<br/>true on the edit page}
    M -- yes --> SHOW[Include assignments]
    M -- no --> S{plan_month_settings.staff_visible<br/>for this month}
    S -- true --> SHOW
    S -- false or no row --> HIDE[All six assignments returned as null]
```

```mermaid
sequenceDiagram
    autonumber
    actor P as Planner
    participant UI as plan-calendar-edit page
    participant C as PlanCalendarStaffVisibilityController
    participant DB as Database
    actor V as Viewer

    P->>UI: Toggle "show staff" for the month
    UI->>C: PUT /plan-calendar-edit/staff-visibility { month: "2026-11", visible: true }
    C->>DB: upsert plan_month_settings (month, staff_visible)
    opt the month was hidden and is now visible
        C->>DB: acknowledge every changed event of the month<br/>for the users assigned to it (no email)
    end
    C-->>UI: redirect back
    V->>V: Opens /plan-calendar-view?month=2026-11
    Note over V: Assignments are included only while the month is visible
```

- The planner always sees assignments on the edit page.
- The plan calendar view hides them until the month is switched on. A month without a setting is hidden.
- While a month is hidden, nothing tells a user that they are assigned to its events:
    - the calendar page (`/calendar`) shows no category chips and no "assigned" marker on its days (the "Ready to work" marker stays);
    - the plan calendar view has no orange row and no "I know about the change" button (`awaitsChangeAcknowledgement` is `false`);
    - the "Ready to work" confirmation dialog does not list the user's events (`myEventNames` is empty).
- Switching a hidden month on forgets the changes accepted while it was hidden: every changed event of the month counts as acknowledged by the users assigned to it at that moment, and no email is sent. Changes accepted afterwards are flagged and emailed as usual. Saving a month that is already visible changes nothing.

## 4a. The screens on phones and tablets, the export and the theme

- **Layout.** Below `md` (and on phones in landscape) the navigation is a drawer. A plan day row has three parts: date, events with objects, staff. In portrait they stack, in landscape from 600px they sit side by side. The edit page keeps a compact bar with the month arrows, the month and "Today" under the app bar while the page scrolls. Dialogs are full-screen below `sm`.
- **Who sees what.** The "Ready to work" checkbox and the "My events / All events" switch need `plan-calendar.view`. The edit page needs `plan-calendar.edit`, has no filter and always lists all events.
- **Export.** The Export menu of the view page downloads the month as XLSX or PDF (`GET /plan-calendar-view/export/xlsx` and `/pdf`, `plan-calendar.view`). It exports all events of the month, ignoring the filter, one row per event: Date, Category, Event, Objects, Operators, Technics. Operators and Technics stay empty while the staff of the month is hidden, so the export never shows more than the page.
- **Theme.** Every user has a saved `color_scheme` (`light`, `dark`, `system`, edited in the profile dialog on `/`). The app bar (desktop) and the drawer (mobile) toggle light or dark for the current session only (`PUT /color-scheme`); saving the profile clears that toggle. Guests see the light theme.

## 5. Complete timeline for one event

```mermaid
sequenceDiagram
    autonumber
    participant G as Google Sheet
    participant S as System
    actor St as Staff
    actor P as Planner
    actor V as Viewer

    G->>S: Import creates event "Koncert" on 2026-11-12
    St->>S: Mark 2026-11-12 as available (queue by time)
    P->>S: Open edit page, sees who has time and in which order
    P->>S: PUT assignments: operator_1 = Ada, operator_2 = Bob, engineer_1 = Eve
    S-->>P: Saved
    P->>S: Add objects with categories to the event
    P->>S: Show staff for 2026-11
    V->>S: Open plan calendar view
    S-->>V: Event with chips and assigned staff
    Note over G,S: Later the sheet name changes: the event keeps its assignments<br/>until the change is accepted (see accept-import-changes.md)
```

## 6. Edge cases

| Case                                                     | Behaviour                                            |
| -------------------------------------------------------- | ---------------------------------------------------- |
| Assign a user to both operator and engineer of one event | Rejected, one position per event.                    |
| Assign a user already on another event the same day      | Rejected on that position.                           |
| Fill `operator_3` while `operator_2` is empty            | Rejected: _Select the previous position first._      |
| Omit a position key in the request                       | Validation error, send `null` to clear.              |
| Assigned user deleted                                    | The position becomes empty, the event stays.         |
| Accepted import change renames the event                 | Assignments are kept.                                |
| Accepted import change empties the name                  | The event, its objects and assignments are deleted.  |
| User without `plan-calendar.edit`                        | 403 on the assignment and visibility endpoints.      |
| Mark or clear a day before today                         | Rejected (`422`), earlier days are read-only.        |
| Clear a day the user is assigned to events of            | The user is removed from them, planners are mailed.  |
| Clear a day without an event                             | Only the availability is deleted, no email.          |
| Export a month while its staff is hidden                 | The Operators and Technics columns are empty.        |
| Open the calendar page for a month with hidden staff     | No categories and no "assigned" marker on its days.  |
| Show a month whose events changed while it was hidden    | The changes are acknowledged, no flag, no email.     |
| Toggle the theme, then save the profile                  | The saved theme wins, the session toggle is cleared. |
