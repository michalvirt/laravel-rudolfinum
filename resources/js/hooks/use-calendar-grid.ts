import { useMediaQuery } from '@mui/material';

/**
 * Media query of the monthly calendar rule: the 7-column grid is used on
 * landscape tablets and desktop, the list view everywhere else.
 */
export const calendarGridQuery =
    '(min-width: 1000px) and (orientation: landscape)';

/**
 * The same rule as an `sx` key. The monthly calendar renders both layouts and
 * switches them with CSS, so the server render and the first client render stay
 * identical.
 */
export const calendarGridMedia = `@media ${calendarGridQuery}`;

/**
 * Whether the monthly calendar shows the 7-column grid (`true`) or the list
 * view (`false`).
 */
export function useCalendarGrid(): boolean {
    return useMediaQuery(calendarGridQuery);
}
