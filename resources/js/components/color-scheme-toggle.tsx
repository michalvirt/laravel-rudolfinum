import { router } from '@inertiajs/react';
import DarkModeIcon from '@mui/icons-material/DarkMode';
import LightModeIcon from '@mui/icons-material/LightMode';
import { Button, IconButton, Tooltip } from '@mui/material';
import { useColorScheme } from '@mui/material/styles';
import { flushSync } from 'react-dom';
import { useTranslation } from '@/hooks/use-translation';
import { update } from '@/routes/color-scheme';

type Toggleable = 'light' | 'dark';

/**
 * Runs the update inside a View Transition, so the browser cross-fades the old
 * and the new look of the page. Browsers without the API and users who prefer
 * reduced motion get the plain, instant switch.
 */
function withFadeTransition(applyChange: () => void): void {
    const canAnimate =
        typeof document.startViewTransition === 'function' &&
        !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!canAnimate) {
        applyChange();

        return;
    }

    document.startViewTransition(() => flushSync(applyChange));
}

/**
 * Switches between light and dark for the current session only. The server
 * keeps the choice in the session, so the saved scheme of the user applies
 * again after the next login.
 */
function useColorSchemeToggle(): { next: Toggleable; toggle: () => void } {
    const { colorScheme, setMode } = useColorScheme();
    const next: Toggleable = colorScheme === 'dark' ? 'light' : 'dark';

    return {
        next,
        toggle: () => {
            withFadeTransition(() => setMode(next));
            router.put(
                update().url,
                { color_scheme: next },
                { preserveScroll: true, preserveState: true },
            );
        },
    };
}

/**
 * Icon button for the app bar on desktop.
 */
export function ColorSchemeIconToggle() {
    const { t } = useTranslation();
    const { next, toggle } = useColorSchemeToggle();
    const label =
        next === 'dark'
            ? t('theme.switch_to_dark')
            : t('theme.switch_to_light');

    return (
        <Tooltip title={label}>
            <IconButton color="inherit" aria-label={label} onClick={toggle}>
                {next === 'dark' ? <DarkModeIcon /> : <LightModeIcon />}
            </IconButton>
        </Tooltip>
    );
}

/**
 * Full-width button for the drawer on phones.
 */
export function ColorSchemeButtonToggle() {
    const { t } = useTranslation();
    const { next, toggle } = useColorSchemeToggle();

    return (
        <Button
            variant="outlined"
            fullWidth
            onClick={toggle}
            startIcon={next === 'dark' ? <DarkModeIcon /> : <LightModeIcon />}
            sx={{ minHeight: 48 }}
        >
            {next === 'dark' ? t('theme.dark_button') : t('theme.light_button')}
        </Button>
    );
}
