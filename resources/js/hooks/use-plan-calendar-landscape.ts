import { useMediaQuery } from '@mui/material';

/**
 * Media query of the plan calendar rule: the three parts of a row (date and
 * category, event, staff) sit side by side in landscape from 600px width up.
 */
export const planCalendarLandscapeQuery =
    '(orientation: landscape) and (min-width: 600px)';

/**
 * The same rule as an `sx` key. The plan calendar components use it instead of
 * the hook, so the server render and the first client render stay identical.
 */
export const planCalendarLandscapeMedia = `@media ${planCalendarLandscapeQuery}`;

/**
 * Whether the plan calendar view and edit pages show the three-part row side
 * by side (`true`) or stacked (`false`).
 */
export function usePlanCalendarLandscape(): boolean {
    return useMediaQuery(planCalendarLandscapeQuery);
}
