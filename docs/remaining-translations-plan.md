# Remaining translations (Czech and English)

Status: **plan only**. The language infrastructure from [multilanguage-plan.md](multilanguage-plan.md) is already in the application. This plan covers the user-facing English that is still hard-coded, and the Czech text that replaces it.

Stack: Laravel, Inertia React, MUI, TypeScript. Dictionaries are `lang/en.json` and `lang/cs.json`. The React hook is `resources/js/hooks/use-translation.ts`. There is no i18n npm package, and this plan does not add one.

## 1. Goal

Every string a person sees in the interface exists in **Czech and English**, and follows the locale already chosen for that request.

Czech copy uses the formal address (vykání), the same tone as the existing profile strings (`Vaše heslo bylo změněno.`).

## 2. What is already translated

Do not redo these. Both JSON files have the same 67 keys, checked by `tests/Unit/TranslationFilesTest.php`.

| Area                                                     | Where                                                                                                              |
| -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Navigation, log out, theme, colour scheme                | `app-layout.tsx`, `color-scheme-toggle.tsx`                                                                        |
| Profile page and password dialog                         | `welcome.tsx`                                                                                                      |
| Month navigation, today, ready to work                   | `plan-month-navigation.tsx`, `today-button.tsx`, `ready-to-work.tsx`                                               |
| Events filter, export button and hint                    | `plan-events-filter-toggle.tsx`, `plan-export-menu.tsx`                                                            |
| Category table column headings, "Add category"           | `plan-categories.tsx` (columns and the add button only)                                                            |
| Import table column headings that are real words         | `plan-import.tsx` (`Date`, `Service`, `Event`, `Comment`, `Row`)                                                   |
| Shared dialog and table chrome that already calls `t()`  | `confirm-dialog.tsx`, `confirm-delete-dialog.tsx`, `responsive-table.tsx`, `page-header.tsx`, `flash-snackbar.tsx` |
| Login and password-reset framework messages              | `lang/cs/auth.php`, `lang/cs/passwords.php`                                                                        |
| Validation message templates and the profile field names | `lang/cs/validation.php`                                                                                           |
| Email subjects and bodies                                | `lang/{cs,en}/email_notifications.php`                                                                             |
| Month and weekday names                                  | Carbon `translatedFormat` in `CalendarController` and `PlanCalendarBuilder`                                        |
| MUI pagination                                           | `csCZ` / `enUS` in `resources/js/app.tsx`                                                                          |

`common.cancel`, `common.save`, `common.delete` and `common.log_in` already exist. The screens below still spell those words out in English instead of calling `t()`.

## 3. Decisions kept from the first plan

| Topic                          | Decision                                                                                                                                                                                          |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Source of truth                | `lang/en.json` and `lang/cs.json`, read in React with `t()` and on the server with `__()`.                                                                                                        |
| Key style                      | Dotted keys, as in the current files: `accounts.add`, `flash.event.added`. Placeholders in JSON that React interpolates are `{name}`. Placeholders that PHP interpolates with `__()` are `:name`. |
| Plurals in React               | `key_one`, `key_few`, `key_other`. Czech needs all three. English needs `one` and `other`. The parity test already enforces this.                                                                 |
| Plurals on the server          | One JSON value and `trans_choice()`, with Laravel intervals: `{1} …\|[2,4] …\|[5,*] …`.                                                                                                           |
| A page is finished in one step | Titles, labels, placeholders, empty states, dialogs, `aria-label` and the flash messages of that page move together.                                                                              |
| Guests                         | No language switcher on the login page. Guests use `APP_LOCALE` (`.env.example` is `cs`). The login form must still call `t()`, otherwise a Czech guest sees English buttons.                     |
| Email language                 | Stays the per-notification setting. Moving emails to the recipient's locale is a behaviour change and is out of this plan. The settings screen only gets its chrome translated.                   |
| Stored content                 | Category labels, sheet cells, permission-group names (`Administrators`, `Planners`, `Viewers`) and rows already saved in `email_notification_action_settings.label` stay as stored.               |
| Sheet column titles            | `Operator 1`, `Operator 2`, `HTL 1`, `HTL 2` on the import page stay in every language. The file already says so. `XLSX` and `PDF` stay as they are.                                              |
| Dates                          | `d.m.` / `d.m.Y` / `dd.mm.yyyy` stay for both languages. Month and weekday names already follow the locale.                                                                                       |
| New dependencies               | None.                                                                                                                                                                                             |

## 4. How to apply a string

**React.** Add the key to both JSON files, then replace the literal with `t('accounts.add')` or `t('accounts.edit_of', { name })`. Reuse `common.*` and `profile.edit.*` when the English text is the same word.

**PHP.** Replace the literal with `__('flash.account.created', ['name' => $account->fullName()])`. Flash text is translated on the server before it reaches the snackbar, so the React side does not translate it again.

**Enums shown in the UI.** `Permission::label()` returns `__('enums.permission.'.$this->value)` for every case, including the ones that currently fall through to the raw value (`calendar.view`, …). The email-notifications permission `<select>` must render `label()`, not `permission.value`.

**New default names.** `EmailNotificationAction::defaultLabel()` returns a translated string. That text is copied into the database when a setting row is created. Existing rows are not rewritten.

## 5. Shared keys

Add these once and use them on every screen that still has the English word.

| Key                       | English          | Czech           |
| ------------------------- | ---------------- | --------------- |
| `common.create`           | Create           | Vytvořit        |
| `common.add`              | Add              | Přidat          |
| `common.edit`             | Edit             | Upravit         |
| `common.close`            | Close            | Zavřít          |
| `common.confirm`          | Confirm          | Potvrdit        |
| `common.password`         | Password         | Heslo           |
| `common.confirm_password` | Confirm password | Potvrzení hesla |
| `common.name`             | Name             | Jméno           |
| `common.email`            | Email            | E-mail          |
| `common.preview`          | Preview          | Náhled          |
| `common.all`              | All              | Vše             |
| `common.enabled`          | Enabled          | Zapnuto         |

Already present, reuse as-is: `common.cancel` Zrušit, `common.save` Uložit, `common.delete` Smazat, `common.log_in` Přihlásit se, `common.actions` Akce, `profile.edit.surname` Příjmení, `profile.edit.phone` Telefon, `profile.no_group` Bez skupiny, `plan_categories.columns.label` Název, `plan_categories.columns.background` Pozadí, `plan_categories.columns.font` Písmo.

`nav.accounts`, `nav.email_notifications`, `nav.plan_calendar_edit` and `nav.plan_calendar_view` are the page titles. The pages should use those keys for `<Head>` and the heading instead of a second copy.

## 6. Login

File: `resources/js/pages/login.tsx`. The page does not call `t()` today.

| Key                 | English     | Czech             | Notes                                  |
| ------------------- | ----------- | ----------------- | -------------------------------------- |
| `common.log_in`     | Log in      | Přihlásit se      | Title, heading and button. Key exists. |
| `common.email`      | Email       | E-mail            |                                        |
| `common.password`   | Password    | Heslo             |                                        |
| `login.remember_me` | Remember me | Zapamatovat si mě | New.                                   |

Server errors on this page already use `__('auth.failed')` and `__('auth.throttle')`.

## 7. Accounts

File: `resources/js/pages/accounts.tsx`.

| Key                                 | English                                                                                                                          | Czech                                                                                                                                  |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `accounts.add`                      | Add account                                                                                                                      | Přidat účet                                                                                                                            |
| `accounts.edit`                     | Edit account                                                                                                                     | Upravit účet                                                                                                                           |
| `accounts.search`                   | Search accounts                                                                                                                  | Hledat účty                                                                                                                            |
| `accounts.empty`                    | No accounts found.                                                                                                               | Žádné účty nebyly nalezeny.                                                                                                            |
| `accounts.permission_group`         | Permission group                                                                                                                 | Skupina oprávnění                                                                                                                      |
| `accounts.you`                      | You                                                                                                                              | Vy                                                                                                                                     |
| `accounts.notifications`            | Notifications                                                                                                                    | Notifikace                                                                                                                             |
| `accounts.notifications_by_group`   | Notifications per permission group                                                                                               | Notifikace podle skupiny oprávnění                                                                                                     |
| `accounts.no_groups`                | No permission groups found.                                                                                                      | Žádné skupiny oprávnění nebyly nalezeny.                                                                                               |
| `accounts.edit_of`                  | Edit {name}                                                                                                                      | Upravit uživatele {name}                                                                                                               |
| `accounts.reset_password`           | Reset password                                                                                                                   | Obnovit heslo                                                                                                                          |
| `accounts.reset_password_of`        | Reset password of {name}                                                                                                         | Obnovit heslo uživatele {name}                                                                                                         |
| `accounts.delete_of`                | Delete {name}                                                                                                                    | Smazat uživatele {name}                                                                                                                |
| `accounts.cannot_delete_self`       | You cannot delete your own account                                                                                               | Vlastní účet nelze smazat                                                                                                              |
| `accounts.edit_notifications`       | Edit notifications                                                                                                               | Upravit notifikace                                                                                                                     |
| `accounts.edit_notifications_of`    | Edit notifications of {name}                                                                                                     | Upravit notifikace uživatele {name}                                                                                                    |
| `accounts.notifications_of`         | Notifications of {group}                                                                                                         | Notifikace skupiny {group}                                                                                                             |
| `accounts.also_from_group`          | also granted by {group}, one email is sent                                                                                       | uděluje i skupina {group}, odešle se jeden e-mail                                                                                      |
| `accounts.group_notifications_help` | Every user in this group receives these notifications. A user who also has the permission set directly still receives one email. | Každý uživatel v této skupině tyto notifikace dostává. Uživatel, který má oprávnění nastavené i přímo, dostane stále jen jeden e-mail. |
| `accounts.reset_password_help`      | Set a new password for {name}. Their other sessions will be signed out.                                                          | Nastavte nové heslo pro uživatele {name}. Jeho ostatní relace budou odhlášeny.                                                         |
| `accounts.delete_title`             | Delete account                                                                                                                   | Smazat účet                                                                                                                            |
| `accounts.delete_confirm`           | Delete the account of {name} ({email})? This cannot be undone.                                                                   | Smazat účet uživatele {name} ({email})? Tuto akci nelze vrátit.                                                                        |

Permission chips use `Permission::label()` (section 12).

## 8. Plan categories

File: `resources/js/pages/plan-categories.tsx`. The add button and the column headings are done. The dialog and the row actions are not.

| Key                         | English                                             | Czech                                             |
| --------------------------- | --------------------------------------------------- | ------------------------------------------------- |
| `categories.add_title`      | Add category                                        | Přidat kategorii                                  |
| `categories.edit_title`     | Edit category                                       | Upravit kategorii                                 |
| `categories.empty`          | No categories yet.                                  | Zatím tu nejsou žádné kategorie.                  |
| `categories.edit_of`        | Edit {label}                                        | Upravit kategorii {label}                         |
| `categories.delete_of`      | Delete {label}                                      | Smazat kategorii {label}                          |
| `categories.delete_title`   | Delete category                                     | Smazat kategorii                                  |
| `categories.delete_confirm` | Delete the category {label}? This cannot be undone. | Smazat kategorii {label}? Tuto akci nelze vrátit. |

`Label`, `Background color`, `Font color`, `Preview`, `Cancel`, `Create`, `Save`, `Edit` and `Delete` use the shared keys. "Background color" / "Font color" are `plan_categories.columns.background` and `plan_categories.columns.font` (Pozadí, Písmo). If the dialog should say the longer form, add `categories.background_color` = Barva pozadí and `categories.font_color` = Barva písma, and use those in the dialog only.

## 9. Plan calendar view

File: `resources/js/pages/plan-calendar-view.tsx`. Staff headings come from `resources/js/components/plan-staff-grid.tsx`.

| Key                                  | English                                                                             | Czech                                                             |
| ------------------------------------ | ----------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| `plan_view.empty_mine`               | You have no events in this month. Showing all events.                               | V tomto měsíci nemáte žádné události. Zobrazují se všechny.       |
| `plan_view.acknowledge`              | I know about the change                                                             | O změně vím                                                       |
| `plan_view.remove_availability`      | Remove availability on {date}?                                                      | Zrušit dostupnost dne {date}?                                     |
| `plan_view.remove_availability_body` | You will no longer be marked as ready to work on {date}.                            | Dne {date} už nebudete označeni jako připraveni pracovat.         |
| `plan_view.assigned_one`             | You are assigned to this event on that day:                                         | V ten den jste přiřazeni k této události:                         |
| `plan_view.assigned_other`           | You are assigned to these events on that day:                                       | V ten den jste přiřazeni k těmto událostem:                       |
| `plan_view.event_without_name`       | Event without a name                                                                | Událost bez názvu                                                 |
| `plan_view.removed_from_one`         | You will be removed from it and the planners and administrators will be notified.   | Budete z ní odebráni a plánovači a správci dostanou upozornění.   |
| `plan_view.removed_from_other`       | You will be removed from them and the planners and administrators will be notified. | Budete z nich odebráni a plánovači a správci dostanou upozornění. |
| `plan_staff.operators`               | Operators                                                                           | Operátoři                                                         |
| `plan_staff.operator`                | Operator {n}                                                                        | Operátor {n}                                                      |
| `plan_staff.engineers`               | Engineers                                                                           | Technici                                                          |
| `plan_staff.engineer`                | Engineer {n}                                                                        | Technik {n}                                                       |

The page title uses `nav.plan_calendar_view` (Zobrazení plánu). `Confirm` uses `common.confirm`.

## 10. Plan calendar edit

File: `resources/js/pages/plan-calendar-edit.tsx`.

| Key                          | English                                                  | Czech                                                     |
| ---------------------------- | -------------------------------------------------------- | --------------------------------------------------------- |
| `plan_edit.show_staff`       | Show operators and engineers in view                     | Zobrazit ve zobrazení operátory a techniky                |
| `plan_edit.assigned_days`    | Assigned days                                            | Přiřazené dny                                             |
| `plan_edit.no_staff`         | There is no staff to assign.                             | Není koho přiřadit.                                       |
| `plan_edit.no_categories`    | There are no categories yet, so objects cannot be added. | Zatím nejsou žádné kategorie, takže objekty nelze přidat. |
| `plan_edit.create_category`  | Create one on the categories page.                       | Vytvořte ji na stránce kategorií.                         |
| `plan_edit.ask_admin`        | Ask an administrator to create one.                      | Požádejte správce, aby ji vytvořil.                       |
| `plan_edit.add_event`        | Add event                                                | Přidat událost                                            |
| `plan_edit.add_object`       | Add object                                               | Přidat objekt                                             |
| `plan_edit.edit_object`      | Edit object                                              | Upravit objekt                                            |
| `plan_edit.text`             | Text                                                     | Text                                                      |
| `plan_edit.category`         | Category                                                 | Kategorie                                                 |
| `plan_edit.reorder`          | Drag to change the order (or press Alt + arrow keys)     | Pořadí změníte přetažením (nebo Alt a šipkami)            |
| `plan_edit.have_time`        | Have time                                                | Mají čas                                                  |
| `plan_edit.others`           | Others                                                   | Ostatní                                                   |
| `plan_edit.show_original`    | Show original text                                       | Zobrazit původní text                                     |
| `plan_edit.added_by_hand`    | Event added by hand                                      | Událost přidaná ručně                                     |
| `plan_edit.changed_fields`   | Changed in the sheet: {fields}                           | Změněno v tabulce: {fields}                               |
| `plan_edit.changed_in_sheet` | Changed in sheet                                         | Změněno v tabulce                                         |
| `plan_edit.remove_the_event` | Remove the event                                         | Odebrat událost                                           |
| `plan_edit.remove_event`     | Remove event                                             | Odebrat událost                                           |

The page title uses `nav.plan_calendar_edit` (Úprava plánu). `Cancel`, `Add` and `Save` use the shared keys.

## 11. Plan import

File: `resources/js/pages/plan-import.tsx`. The page title already uses `nav.import_plan` / `nav.import_plan_full`. Row, date, service, event and comment already use `t()`. Leave `Operator 1`, `Operator 2`, `HTL 1` and `HTL 2` untranslated.

| Key                      | English                                                                                   | Czech                                                                              |
| ------------------------ | ----------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| `import.add`             | Add import                                                                                | Přidat import                                                                      |
| `import.edit_of`         | Edit import of {name}                                                                     | Upravit import {name}                                                              |
| `import.api_key`         | Google API key                                                                            | Klíč Google API                                                                    |
| `import.api_key_help`    | Leave empty to use the saved key.                                                         | Ponechte prázdné, chcete-li použít uložený klíč.                                   |
| `import.sheet_id`        | Sheet id                                                                                  | ID tabulky                                                                         |
| `import.sheet_id_help`   | The id or the whole URL of the spreadsheet.                                               | ID nebo celá adresa tabulky.                                                       |
| `import.load_tabs`       | Load tabs                                                                                 | Načíst listy                                                                       |
| `import.month_tab`       | Month tab                                                                                 | List měsíce                                                                        |
| `import.load_tabs_first` | Load the tabs first.                                                                      | Nejprve načtěte listy.                                                             |
| `import.select_tab`      | Select a tab                                                                              | Vyberte list                                                                       |
| `import.rows_from`       | Rows from                                                                                 | Řádky od                                                                           |
| `import.rows_to`         | Rows to                                                                                   | Řádky do                                                                           |
| `import.year`            | Year                                                                                      | Rok                                                                                |
| `import.year_help`       | Sheet dates have no year.                                                                 | Data v tabulce nemají rok.                                                         |
| `import.automatic`       | Import automatically (cron)                                                               | Importovat automaticky (cron)                                                      |
| `import.cron`            | Cron expression                                                                           | Výraz cron                                                                         |
| `import.cron_help`       | Minute hour day month weekday, e.g. 0 * * * * is hourly.                                  | Minuta hodina den měsíc den v týdnu, např. 0 * * * * je každou hodinu.             |
| `import.empty`           | No imports yet. Add one to load a month from Google Sheets.                               | Zatím tu není žádný import. Přidejte ho, aby se načetl měsíc z Google Sheets.      |
| `import.tab`             | Tab                                                                                       | List                                                                               |
| `import.rows`            | Rows                                                                                      | Řádky                                                                              |
| `import.schedule`        | Schedule                                                                                  | Plán                                                                               |
| `import.manual`          | Manual                                                                                    | Ručně                                                                              |
| `import.last`            | Last import                                                                               | Poslední import                                                                    |
| `import.never`           | Never                                                                                     | Nikdy                                                                              |
| `import.show_rows`       | Show imported rows                                                                        | Zobrazit naimportované řádky                                                       |
| `import.show_rows_of`    | Show rows of {name}                                                                       | Zobrazit řádky importu {name}                                                      |
| `import.run_again`       | Run again                                                                                 | Spustit znovu                                                                      |
| `import.run_of`          | Run import of {name}                                                                      | Spustit import {name}                                                              |
| `import.running`         | An import is running                                                                      | Import právě běží                                                                  |
| `import.delete_of`       | Delete import of {name}                                                                   | Smazat import {name}                                                               |
| `import.rows_of`         | Rows of {name}                                                                            | Řádky importu {name}                                                               |
| `import.accept_all`      | Accept all changes                                                                        | Přijmout všechny změny                                                             |
| `import.nothing_yet`     | Nothing has been imported from this tab yet. Run the import.                              | Z tohoto listu zatím nic naimportováno nebylo. Spusťte import.                     |
| `import.check`           | Check                                                                                     | Kontrola                                                                           |
| `import.changed`         | Changed                                                                                   | Změněno                                                                            |
| `import.same`            | Same                                                                                      | Beze změny                                                                         |
| `import.accept_sheet`    | Accept the sheet values                                                                   | Přijmout hodnoty z tabulky                                                         |
| `import.accept_of`       | Accept changes of {date}                                                                  | Přijmout změny dne {date}                                                          |
| `import.delete_title`    | Delete import                                                                             | Smazat import                                                                      |
| `import.delete_confirm`  | Delete the import of {name}? The rows it imported and the plan calendar stay as they are. | Smazat import {name}? Naimportované řádky a plánovací kalendář zůstanou, jak jsou. |

Count lines, React plural keys:

| Key                             | English                      | Czech                   |
| ------------------------------- | ---------------------------- | ----------------------- |
| `import.changed_count_one`      | {count} changed              | {count} změna           |
| `import.changed_count_few`      | {count} changed              | {count} změny           |
| `import.changed_count_other`    | {count} changed              | {count} změn            |
| `import.changed_in_sheet_one`   | {count} changed in the sheet | {count} změna v tabulce |
| `import.changed_in_sheet_few`   | {count} changed in the sheet | {count} změny v tabulce |
| `import.changed_in_sheet_other` | {count} changed in the sheet | {count} změn v tabulce  |

English only needs `_one` and `_other` (same sentence). The status chip must not print the raw `success` / `failed`:

| Key                     | English | Czech  |
| ----------------------- | ------- | ------ |
| `import.status.success` | Success | Úspěch |
| `import.status.failed`  | Failed  | Chyba  |

`GoogleSheetImporter::summarize()` is stored on the import row. New runs use the locale of the request (or `APP_LOCALE` for the scheduler). Old stored sentences are not rewritten.

| Key              | English                                               | Czech                                                       |
| ---------------- | ----------------------------------------------------- | ----------------------------------------------------------- |
| `import.summary` | :created new, :changed changed, :unchanged unchanged. | :created nových, :changed změněných, :unchanged beze změny. |

## 12. Email notifications screen

File: `resources/js/pages/email-notifications.tsx`. The page title uses `nav.email_notifications`. Mail templates are already bilingual and are not part of this list.

The state chip must not print `sent`, `failed` or `pending`. The receiver `<select>` must not print `calendar.view` and the other raw values. It prints `Permission::label()`.

| Key                                  | English                                                                   | Czech                                                                      |
| ------------------------------------ | ------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `notifications.section`              | Notifications                                                             | Notifikace                                                                 |
| `notifications.send.immediate`       | Immediately after the action                                              | Ihned po akci                                                              |
| `notifications.send.batch`           | In a batch every few minutes                                              | V dávce jednou za několik minut                                            |
| `notifications.last_batch`           | Last batch sent:                                                          | Poslední dávka odeslána:                                                   |
| `notifications.enable`               | Enable {label}                                                            | Zapnout: {label}                                                           |
| `notifications.edit_of`              | Edit {label}                                                              | Upravit: {label}                                                           |
| `notifications.edit_title`           | Edit notification                                                         | Upravit notifikaci                                                         |
| `notifications.action_name`          | Name of the action                                                        | Název akce                                                                 |
| `notifications.sending`              | Sending                                                                   | Odesílání                                                                  |
| `notifications.batch_interval`       | Batch interval (minutes)                                                  | Interval dávky (minuty)                                                    |
| `notifications.template_language`    | Template language                                                         | Jazyk šablony                                                              |
| `notifications.language.en`          | English                                                                   | English                                                                    |
| `notifications.language.cs`          | Czech                                                                     | Čeština                                                                    |
| `notifications.receiver_permission`  | Receiver permission                                                       | Oprávnění příjemce                                                         |
| `notifications.receiver_help`        | Users whose permission group has this permission receive the notification | Notifikaci dostanou uživatelé, jejichž skupina oprávnění toto oprávnění má |
| `notifications.filter_state`         | Filter by sending state                                                   | Filtrovat podle stavu odeslání                                             |
| `notifications.none`                 | No notifications yet.                                                     | Zatím tu nejsou žádné notifikace.                                          |
| `notifications.columns.created`      | Created                                                                   | Vytvořeno                                                                  |
| `notifications.columns.action`       | Action                                                                    | Akce                                                                       |
| `notifications.columns.receiver`     | Receiver                                                                  | Příjemce                                                                   |
| `notifications.columns.subject`      | Subject                                                                   | Předmět                                                                    |
| `notifications.columns.state`        | State                                                                     | Stav                                                                       |
| `notifications.columns.last_attempt` | Last attempt                                                              | Poslední pokus                                                             |
| `notifications.show`                 | Show the email                                                            | Zobrazit e-mail                                                            |
| `notifications.show_of`              | Show {subject}                                                            | Zobrazit: {subject}                                                        |
| `notifications.send_now`             | Send now                                                                  | Odeslat teď                                                                |
| `notifications.send_of`              | Send {subject}                                                            | Odeslat: {subject}                                                         |
| `notifications.delete_of`            | Delete {subject}                                                          | Smazat: {subject}                                                          |
| `notifications.delete_title`         | Delete notification                                                       | Smazat notifikaci                                                          |
| `notifications.delete_confirm`       | Delete the notification for {email}? This cannot be undone.               | Smazat notifikaci pro {email}? Tuto akci nelze vrátit.                     |
| `notifications.to`                   | To:                                                                       | Komu:                                                                      |
| `notifications.error`                | Error:                                                                    | Chyba:                                                                     |
| `notifications.send_pending`         | Send pending now                                                          | Odeslat čekající                                                           |
| `notifications.resend_failed`        | Resend all failed                                                         | Znovu odeslat neúspěšné                                                    |
| `notifications.state.sent`           | Sent                                                                      | Odesláno                                                                   |
| `notifications.state.failed`         | Failed                                                                    | Chyba                                                                      |
| `notifications.state.pending`        | Pending                                                                   | Čeká                                                                       |

Count lines:

| Key                                  | English                      | Czech                         |
| ------------------------------------ | ---------------------------- | ----------------------------- |
| `notifications.batch_every_one`      | In a batch every {count} min | V dávce každou {count} minutu |
| `notifications.batch_every_few`      | In a batch every {count} min | V dávce každé {count} minuty  |
| `notifications.batch_every_other`    | In a batch every {count} min | V dávce každých {count} minut |
| `notifications.filter.sent_one`      | Sent ({count})               | Odeslané ({count})            |
| `notifications.filter.sent_few`      | Sent ({count})               | Odeslané ({count})            |
| `notifications.filter.sent_other`    | Sent ({count})               | Odeslané ({count})            |
| `notifications.filter.failed_one`    | Failed ({count})             | Neúspěšné ({count})           |
| `notifications.filter.failed_few`    | Failed ({count})             | Neúspěšné ({count})           |
| `notifications.filter.failed_other`  | Failed ({count})             | Neúspěšné ({count})           |
| `notifications.filter.pending_one`   | Pending ({count})            | Čekající ({count})            |
| `notifications.filter.pending_few`   | Pending ({count})            | Čekající ({count})            |
| `notifications.filter.pending_other` | Pending ({count})            | Čekající ({count})            |

`English` and `Czech` in the template-language select stay the native names (`English`, `Čeština`), same as `language-select.tsx`. The table above uses `English` for the English option in both columns on purpose.

## 13. Permission labels

`Permission::label()` today translates three notification permissions and returns the raw value for the rest. Every case gets a key. The value in parentheses is the enum value and the suffix of the key `enums.permission.{value}`.

| Key suffix                             | English                                | Czech                             |
| -------------------------------------- | -------------------------------------- | --------------------------------- |
| `calendar.view`                        | View the calendar                      | Zobrazit kalendář                 |
| `plan-calendar.view`                   | View the plan calendar                 | Zobrazit plánovací kalendář       |
| `accounts.manage`                      | Manage accounts                        | Spravovat účty                    |
| `plan-import.manage`                   | Manage the plan import                 | Spravovat import plánu            |
| `plan-calendar.edit`                   | Edit the plan calendar                 | Upravovat plánovací kalendář      |
| `plan-categories.manage`               | Manage plan categories                 | Spravovat kategorie plánu         |
| `email-notifications.manage`           | Manage email notifications             | Spravovat e-mailové notifikace    |
| `importGoogleSheet.notification`       | Google Sheet import notification       | Notifikace importu z Google Sheet |
| `planEventChange.notification`         | Plan event change notification         | Notifikace změny události v plánu |
| `planAvailabilityRemoved.notification` | Plan availability removed notification | Notifikace zrušení dostupnosti    |

JSON keys cannot contain some of these characters if Laravel treats them as nested paths. Use a flat key with the dots escaped the way the current files do (`nav.plan_calendar_view` is a single key, not nesting). A key such as `enums.permission.calendar.view` is still one flat string. Confirm both files stay flat objects; do not convert them to nested JSON.

Default names for a **new** notification setting (`defaultLabel()`). Existing database labels are left alone.

| Key                                                   | English                   | Czech                       |
| ----------------------------------------------------- | ------------------------- | --------------------------- |
| `enums.notification_action.import_google_sheet`       | Google Sheet import       | Import z Google Sheet       |
| `enums.notification_action.plan_event_change`         | Plan event change         | Změna události v plánu      |
| `enums.notification_action.plan_availability_removed` | Plan availability removed | Zrušení dostupnosti v plánu |

## 14. Flash, validation and importer errors

These are English literals in PHP today. Profile flashes and the login errors are the exception and stay as they are.

### Availability, events, objects, categories

| Key                          | English                                                                 | Czech                                                                          |
| ---------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `flash.availability.removed` | You were removed from the day and the planners were notified.           | Byli jste z toho dne odebráni a plánovači dostali upozornění.                  |
| `flash.event.added`          | Event was added.                                                        | Událost byla přidána.                                                          |
| `flash.event.removed`        | Event was removed.                                                      | Událost byla odebrána.                                                         |
| `flash.object.added`         | Object was added.                                                       | Objekt byl přidán.                                                             |
| `flash.object.updated`       | Object was updated.                                                     | Objekt byl upraven.                                                            |
| `flash.object.removed`       | Object was removed.                                                     | Objekt byl odebrán.                                                            |
| `flash.category.created`     | Category :label was created.                                            | Kategorie :label byla vytvořena.                                               |
| `flash.category.updated`     | Category :label was updated.                                            | Kategorie :label byla upravena.                                                |
| `flash.category.deleted`     | Category :label was deleted.                                            | Kategorie :label byla smazána.                                                 |
| `validation.category.in_use` | Category :label is used by :count objects. Remove or change them first. | Kategorie :label je použitá u :count objektů. Nejprve je odeberte nebo změňte. |

`:count` in `validation.category.in_use` needs `trans_choice()`:

|           | English                                                                 | Czech                                                                          |
| --------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| one       | Category :label is used by :count object. Remove or change it first.    | Kategorie :label je použitá u :count objektu. Nejprve ho odeberte nebo změňte. |
| few (2–4) | Category :label is used by :count objects. Remove or change them first. | Kategorie :label je použitá u :count objektů. Nejprve je odeberte nebo změňte. |
| other     | Category :label is used by :count objects. Remove or change them first. | Kategorie :label je použitá u :count objektů. Nejprve je odeberte nebo změňte. |

### Accounts and notifications

| Key                                 | English                                             | Czech                                               |
| ----------------------------------- | --------------------------------------------------- | --------------------------------------------------- |
| `flash.account.created`             | Account :name was created.                          | Účet :name byl vytvořen.                            |
| `flash.account.updated`             | Account :name was updated.                          | Účet :name byl upraven.                             |
| `flash.account.deleted`             | Account :name was deleted.                          | Účet :name byl smazán.                              |
| `flash.account.cannot_delete_self`  | You cannot delete your own account.                 | Vlastní účet nelze smazat.                          |
| `flash.account.password_reset`      | Password of :name was reset.                        | Heslo uživatele :name bylo obnoveno.                |
| `flash.group_notifications.saved`   | Notification permissions of group :name were saved. | Oprávnění k notifikacím skupiny :name byla uložena. |
| `flash.notification.deleted`        | Notification for :email was deleted.                | Notifikace pro :email byla smazána.                 |
| `flash.notification_settings.saved` | Settings of :label were saved.                      | Nastavení „:label“ bylo uloženo.                    |
| `flash.notification.already_sent`   | Notification for :email was already sent.           | Notifikace pro :email už byla odeslána.             |
| `flash.notification.sent`           | Notification for :email was sent.                   | Notifikace pro :email byla odeslána.                |
| `flash.notification.send_failed`    | Notification for :email could not be sent: :error   | Notifikaci pro :email se nepodařilo odeslat: :error |

`flash.notification.send_pending` and `flash.notification.resend_failed` use `trans_choice()`:

| Key                                | Form  | English                                 | Czech                                         |
| ---------------------------------- | ----- | --------------------------------------- | --------------------------------------------- |
| `flash.notification.send_pending`  | one   | Sent :count waiting notification.       | Odeslána :count čekající notifikace.          |
|                                    | few   | Sent :count waiting notifications.      | Odeslány :count čekající notifikace.          |
|                                    | other | Sent :count waiting notifications.      | Odesláno :count čekajících notifikací.        |
| `flash.notification.resend_failed` | one   | Sent :count failed notification again.  | Znovu odeslána :count neúspěšná notifikace.   |
|                                    | few   | Sent :count failed notifications again. | Znovu odeslány :count neúspěšné notifikace.   |
|                                    | other | Sent :count failed notifications again. | Znovu odesláno :count neúspěšných notifikací. |

### Import

| Key                                     | English                                                                                      | Czech                                                                                 |
| --------------------------------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `flash.import.created`                  | Import of :name was created. Run it to load the rows.                                        | Import :name byl vytvořen. Spusťte ho, aby se načetly řádky.                          |
| `flash.import.updated`                  | Import of :name was updated.                                                                 | Import :name byl upraven.                                                             |
| `flash.import.deleted`                  | Import of :name was deleted.                                                                 | Import :name byl smazán.                                                              |
| `flash.import.finished`                 | Import finished: :summary                                                                    | Import dokončen: :summary                                                             |
| `flash.import.skipped_rows`             | Skipped rows without a valid or unique date: :rows.                                          | Přeskočené řádky bez platného nebo jedinečného data: :rows.                           |
| `flash.import.change_accepted`          | Changes of :date were accepted.                                                              | Změny dne :date byly přijaty.                                                         |
| `validation.import.tab_missing`         | The tab does not exist in the spreadsheet.                                                   | List v tabulce neexistuje.                                                            |
| `validation.assignments.one_position`   | A user can be assigned to only one position of an event.                                     | Uživatele lze k události přiřadit jen na jednu pozici.                                |
| `validation.assignments.previous_first` | Select the previous position first.                                                          | Nejprve vyberte předchozí pozici.                                                     |
| `validation.assignments.same_day`       | This user is already assigned to another event on the same day.                              | Tento uživatel je v ten den už přiřazen k jiné události.                              |
| `validation.objects.order`              | The order must contain every object of the event exactly once.                               | Pořadí musí obsahovat každý objekt události právě jednou.                             |
| `validation.import.cron`                | The cron expression is not valid.                                                            | Výraz cron není platný.                                                               |
| `validation.import.not_ready`           | Save the connection, the tab, the rows and the year before importing.                        | Před importem uložte připojení, list, řádky a rok.                                    |
| `validation.import.no_dated_rows`       | The range :range does not contain any rows with a date.                                      | Rozsah :range neobsahuje žádné řádky s datem.                                         |
| `validation.import.google_rejected`     | Google Sheets rejected the request (HTTP :status)                                            | Google Sheets požadavek odmítl (HTTP :status)                                         |
| `validation.import.google_check`        | Check the API key, the sheet id and that the sheet is shared with everyone who has the link. | Zkontrolujte klíč API, ID tabulky a to, že je tabulka sdílená s každým, kdo má odkaz. |
| `validation.import.google_unreachable`  | Google Sheets could not be reached. Try again later.                                         | Google Sheets se nepodařilo kontaktovat. Zkuste to později.                           |

`flash.import.changes_accepted` uses `trans_choice()`:

| Form  | English                          | Czech                       |
| ----- | -------------------------------- | --------------------------- |
| one   | Accepted changes of :count row.  | Přijaty změny :count řádku. |
| few   | Accepted changes of :count rows. | Přijaty změny :count řádků. |
| other | Accepted changes of :count rows. | Přijaty změny :count řádků. |

### Validation attribute names

`lang/cs/validation.php` `attributes` names the profile fields only. Add the import, category and object fields so a Czech message does not say `api_key` or `sheet_name`. Add the same names to a published `lang/en/validation.php` `attributes` array so English says "API key" rather than `api_key`. Publish only that file's `attributes` (and keep the message keys identical so `TranslationFilesTest` still passes), or add the attribute names in both files without publishing the whole English catalogue if the test only compares files that exist on both sides. Read the test before choosing: it compares `lang/cs/*.php` with `lang/en/*.php`. Today `lang/en/` has only `email_notifications.php`, so do not add `lang/en/validation.php` unless the test is updated to allow it or the English file is the full published catalogue.

| Attribute                | English             | Czech              |
| ------------------------ | ------------------- | ------------------ |
| `api_key`                | API key             | klíč API           |
| `sheet_id`               | sheet id            | ID tabulky         |
| `sheet_name`             | tab                 | list               |
| `row_from`               | first row           | první řádek        |
| `row_to`                 | last row            | poslední řádek     |
| `year`                   | year                | rok                |
| `cron_expression`        | cron expression     | výraz cron         |
| `label`                  | label               | název              |
| `background_color`       | background color    | barva pozadí       |
| `font_color`             | font color          | barva písma        |
| `text`                   | text                | text               |
| `category_id`            | category            | kategorie          |
| `language`               | language            | jazyk              |
| `receiver_permission`    | receiver permission | oprávnění příjemce |
| `batch_interval_minutes` | batch interval      | interval dávky     |

Confirm the real attribute names in the form requests before adding them. The left column is the expected name, not a guess to copy blindly.

## 15. Exports and the PDF

Files: `app/Services/PlanCalendarExportTable.php`, `resources/views/exports/plan-calendar-pdf.blade.php`.

`HEADINGS` becomes a method that returns translated headings. The PDF title and the empty row use the same keys. File names (`plan-calendar-YYYY-MM`) stay language-neutral. `d.m.Y` stays.

| Key                      | English                  | Czech                                 |
| ------------------------ | ------------------------ | ------------------------------------- |
| `exports.plan.date`      | Date                     | Datum                                 |
| `exports.plan.category`  | Category                 | Kategorie                             |
| `exports.plan.event`     | Event                    | Událost                               |
| `exports.plan.objects`   | Objects                  | Objekty                               |
| `exports.plan.operators` | Operators                | Operátoři                             |
| `exports.plan.technics`  | Technics                 | Technici                              |
| `exports.plan.title`     | Plan calendar :month     | Plánovací kalendář :month             |
| `exports.plan.empty`     | No events in this month. | V tomto měsíci nejsou žádné události. |

`Technics` is the current English heading for the engineer columns. The Czech word is Technici, matching `plan_staff.engineers`.

## 16. Left in English on purpose

| Text                                                            | Reason                                                                      |
| --------------------------------------------------------------- | --------------------------------------------------------------------------- |
| `Operator 1`, `Operator 2`, `HTL 1`, `HTL 2` on the import grid | Sheet column titles. Already documented in `plan-import.tsx`.               |
| `XLSX`, `PDF`                                                   | Format names.                                                               |
| `Administrators`, `Planners`, `Viewers`                         | Database values. Shown as stored.                                           |
| Category labels such as `Koncert`, `Zkouška`, `Instalace`       | User content.                                                               |
| Sheet cell text, event names, people names                      | User content.                                                               |
| Saved import summaries and email subjects already in the log    | Historical log rows.                                                        |
| Saved notification action names                                 | Edited by an administrator and stored.                                      |
| Laravel's default HTTP error pages                              | No `resources/views/errors` directory. Translating them is a separate task. |

## 17. Order of work

Each phase updates both JSON files, the listed UI or PHP, and the tests that assert the old English sentence. Run `vendor/bin/pint --dirty --format agent` when PHP changes, and `php artisan test --compact` on the affected test file.

| Phase | What moves                                                         | Main files                                                                                                                                                                         |
| ----- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1     | Shared keys, then the login form                                   | `login.tsx`                                                                                                                                                                        |
| 2     | Plan calendar view, staff grid, availability flash                 | `plan-calendar-view.tsx`, `plan-staff-grid.tsx`, `PlanCalendarAvailabilityController`                                                                                              |
| 3     | Plan calendar edit, categories, their flashes and validation       | `plan-calendar-edit.tsx`, `plan-categories.tsx`, `PlanEventController`, `PlanEventObjectController`, `PlanEventCategoryController`, the assignment and reorder requests            |
| 4     | Accounts, permission labels, account flashes                       | `accounts.tsx`, `Permission.php`, `AccountController`, `AccountPasswordController`, `PermissionGroupNotificationPermissionController`                                              |
| 5     | Plan import, importer errors, status labels, validation attributes | `plan-import.tsx`, `PlanImportController`, `PlanImportRunController`, `PlanImportChangeController`, `GoogleSheetImporter.php`, `lang/cs/validation.php`                            |
| 6     | Email notifications screen and its flashes                         | `email-notifications.tsx`, `EmailNotificationController`, `EmailNotificationActionSettingController`, `EmailNotificationSendController`, `EmailNotificationAction::defaultLabel()` |
| 7     | Export headings and the PDF                                        | `PlanCalendarExportTable.php`, `plan-calendar-pdf.blade.php`                                                                                                                       |

After phase 7, search `resources/js` for leftover English in JSX text, `label=`, `aria-label`, `title=` and `placeholder=`, and search `app/` for `Inertia::flash` calls that are still plain strings.

## 18. Tests

Follow `tests/Unit/TranslationFilesTest.php`: new keys exist in both JSON files, placeholders match, and every Czech plural has `one`, `few` and `other`.

Update the feature tests that assert today's English flashes and validation sentences. Where the test user is created with the English locale, assert the English sentence from this plan. Add one example of `trans_choice()` for 1, 2 and 5 on a Czech user (category in use, or accepted import rows).

Browser tests that click English labels need the same labels through `t()`, with the test user on the locale the assertion uses. `phpunit.xml` sets `APP_LOCALE=en`, so a test that does not set the user locale still sees English until it opts into Czech. Leave that default until a test is explicitly about Czech.

Export headings need one feature test that reads the heading row in `cs` and in `en`.

## 19. Done when

- Login, accounts, both plan calendars, categories, import and email notifications show Czech for a Czech user and English for an English user, including dialogs, empty states and `aria-label`s.
- Shared words go through `common.*` (and the profile keys where the word already exists).
- Flash messages, the own-account 403, form-request messages and Google Sheets errors go through `__()`.
- Permission labels are translated for every case. The notifications screen does not show raw permission values or raw `sent` / `failed` / `pending`.
- New import summaries are in the locale of the run. Old log text is untouched.
- XLSX and PDF headings follow the requester's locale. Diacritics still print (DejaVu Sans is already used).
- `TranslationFilesTest` passes, and the feature tests that mention the moved sentences pass.
- No new dependency was added.
