import type { Theme } from '@mui/material/styles';
import { phoneLandscapeQuery } from '@/hooks/use-drawer-layout';

/**
 * Toolbar height of the app bar and of the spacer under it. Both use it, so the
 * fixed bar never covers content. Dense (48px) in phone landscape.
 */
export const toolbarSx = (theme: Theme) => ({
    minHeight: 56,
    [theme.breakpoints.up('sm')]: { minHeight: 64 },
    [`@media ${phoneLandscapeQuery}`]: { minHeight: 48 },
});

/**
 * Makes an element stick right under the fixed app bar while the page scrolls.
 * The element must be a direct child of a tall container.
 */
export const stickyBelowAppBarSx = (theme: Theme) => ({
    position: 'sticky',
    top: 56,
    zIndex: theme.zIndex.appBar - 1,
    [theme.breakpoints.up('sm')]: { top: 64 },
    [`@media ${phoneLandscapeQuery}`]: { top: 48 },
});
