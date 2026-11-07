import type { Theme } from '@mui/material/styles';

/**
 * Background of something that needs attention (a changed event or row): the
 * warning color mixed into the paper color. Unlike a solid warning background
 * it keeps the normal text color readable in the light and the dark scheme.
 */
export const attentionBackground = (theme: Theme): string => {
    const source = (theme as Theme & { vars?: Theme }).vars ?? theme;

    return `color-mix(in srgb, ${source.palette.warning.main} 30%, ${source.palette.background.paper})`;
};
