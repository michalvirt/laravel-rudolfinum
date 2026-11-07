import { useMediaQuery } from '@mui/material';
import type { Theme } from '@mui/material/styles';

/**
 * The navigation drawer replaces the horizontal navigation below `md` and in
 * phone landscape, which is wider than `md` but too short for a tall bar.
 */
export const phoneLandscapeQuery =
    '(orientation: landscape) and (max-height: 500px)';

/**
 * Media query of the drawer rule. Use it as `@media ${drawerLayoutQuery(theme)}`
 * in `sx` to switch the layout with CSS only, which never flickers on SSR.
 */
export function drawerLayoutQuery(theme: Theme): string {
    const belowMd = theme.breakpoints.down('md').replace(/^@media\s*/, '');

    return `${belowMd}, ${phoneLandscapeQuery}`;
}

/**
 * Whether the drawer navigation is in use (below `md` or in phone landscape).
 */
export function useDrawerLayout(): boolean {
    return useMediaQuery(drawerLayoutQuery);
}
