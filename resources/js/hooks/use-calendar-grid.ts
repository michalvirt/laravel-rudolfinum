import { useMediaQuery } from '@mui/material';

/**
 * Media query of the monthly calendar rule: the 7-column grid is used on
 * landscape tablets and desktop, the list view everywhere else.
 */
export const calendarGridQuery =
    '(min-width: 1000px) and (orientation: landscape)';

/**
 * Whether the monthly calendar shows the 7-column grid (`true`) or the list
 * view (`false`).
 */
export function useCalendarGrid(): boolean {
    return useMediaQuery(calendarGridQuery);
}
