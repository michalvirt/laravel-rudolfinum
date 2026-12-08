export type Permission =
    | 'calendar.view'
    | 'plan-calendar.view'
    | 'accounts.manage'
    | 'plan-import.manage'
    | 'plan-calendar.edit'
    | 'plan-categories.manage'
    | 'email-notifications.manage'
    | 'reports.manage'
    | 'plan-month.unpublish'
    | 'importGoogleSheet.notification'
    | 'planEventChange.notification'
    | 'planAvailabilityRemoved.notification'
    | 'planMonthPublished.notification'
    | 'planAssignmentChange.notification';

export type User = {
    id: string;
    name: string;
    surname: string;
    email: string;
    phone: string | null;
    locale: Locale;
    permission_group: string | null;
    permissions: Permission[];
};

export type Auth = {
    user: User | null;
};

/** The theme choices of a user. The toggle in the navigation only switches between light and dark. */
export type ColorScheme = 'light' | 'dark' | 'system';

/** The languages of the application (`App\Enums\Locale`). */
export type Locale = 'cs' | 'en';

/** A language offered in the language select, named in the language itself. */
export type LocaleOption = {
    value: Locale;
    label: string;
};
