import '@fontsource/roboto/300.css';
import '@fontsource/roboto/400.css';
import '@fontsource/roboto/500.css';
import '@fontsource/roboto/700.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { csCZ, enUS } from '@mui/material/locale';
import CssBaseline from '@mui/material/CssBaseline';
import {
    createTheme,
    responsiveFontSizes,
    ThemeProvider,
} from '@mui/material/styles';
import type { Theme, ThemeOptions } from '@mui/material/styles';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import type { ColorScheme, Locale } from '@/types';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const coarsePointer = '@media (pointer: coarse)';

/**
 * The color scheme comes from the server (the saved scheme of the user or the
 * toggle of the session), so MUI never keeps its own mode in local storage
 * (`storageManager={null}`). `AppLayout` keeps the mode in sync with the shared
 * `active_color_scheme` prop.
 *
 * Default MUI look with functional changes only: responsive heading sizes,
 * touch targets of 44-48px on touch devices and compact table cells on phones.
 * Every dialog is full-screen below `sm` (CSS only, so a plain `Dialog` behaves
 * the same as `ResponsiveDialog`, which also keeps its actions in view).
 */
const themeOptions: ThemeOptions = {
    cssVariables: { colorSchemeSelector: 'data-mui-color-scheme' },
    colorSchemes: {
        dark: true,
    },
    components: {
        MuiDialog: {
            styleOverrides: {
                root: ({ theme }) => ({
                    [theme.breakpoints.down('sm')]: {
                        '& .MuiDialog-paper': {
                            margin: 0,
                            width: '100%',
                            maxWidth: '100%',
                            height: '100%',
                            maxHeight: '100%',
                            borderRadius: 0,
                        },
                    },
                }),
            },
        },
        MuiCssBaseline: {
            styleOverrides: {
                body: { overflowWrap: 'break-word' },
                '@media (prefers-reduced-motion: reduce)': {
                    '*, *::before, *::after': {
                        animationDuration: '0.01ms !important',
                        animationIterationCount: '1 !important',
                        transitionDuration: '0.01ms !important',
                        scrollBehavior: 'auto !important',
                    },
                },
            },
        },
        MuiChip: {
            styleOverrides: {
                root: ({ ownerState }) => ({
                    height: 'auto',
                    minHeight: ownerState.size === 'small' ? 24 : 32,
                    [coarsePointer]:
                        ownerState.clickable || ownerState.onDelete
                            ? { minHeight: 44 }
                            : {},
                }),
                label: {
                    whiteSpace: 'normal',
                    overflowWrap: 'anywhere',
                    paddingTop: 2,
                    paddingBottom: 2,
                },
            },
        },
        MuiSnackbar: {
            styleOverrides: {
                root: {
                    marginBottom: 'env(safe-area-inset-bottom, 0px)',
                },
            },
        },
        MuiToggleButton: {
            styleOverrides: {
                root: { [coarsePointer]: { minHeight: 44 } },
            },
        },
        MuiMenuItem: {
            styleOverrides: {
                root: { [coarsePointer]: { minHeight: 48 } },
            },
        },
        MuiOutlinedInput: {
            styleOverrides: {
                input: ({ ownerState }) => ({
                    [coarsePointer]:
                        ownerState.size === 'small' && !ownerState.multiline
                            ? { paddingTop: 10.5, paddingBottom: 10.5 }
                            : {},
                }),
            },
        },
        MuiButton: {
            styleOverrides: {
                root: { [coarsePointer]: { minHeight: 44 } },
            },
        },
        MuiIconButton: {
            styleOverrides: {
                root: { [coarsePointer]: { minWidth: 48, minHeight: 48 } },
            },
        },
        MuiCheckbox: {
            styleOverrides: {
                root: ({ ownerState }) => ({
                    [coarsePointer]: {
                        padding: ownerState.size === 'small' ? 14 : 12,
                    },
                }),
            },
        },
        MuiSwitch: {
            styleOverrides: {
                root: ({ ownerState }) => ({
                    [coarsePointer]:
                        ownerState.size === 'small'
                            ? {
                                  width: 52,
                                  height: 48,
                                  padding: '19px 13px',
                                  '& .MuiSwitch-switchBase': {
                                      padding: 16,
                                      left: -6,
                                  },
                              }
                            : {
                                  width: 68,
                                  height: 48,
                                  padding: 17,
                                  '& .MuiSwitch-switchBase': {
                                      padding: 14,
                                  },
                              },
                }),
            },
        },
        MuiTableCell: {
            styleOverrides: {
                root: ({ ownerState, theme }) => ({
                    [theme.breakpoints.down('sm')]:
                        ownerState.padding === 'normal'
                            ? {
                                  padding:
                                      ownerState.size === 'small'
                                          ? '6px 8px'
                                          : '8px 12px',
                              }
                            : {},
                }),
            },
        },
    },
};

/**
 * One theme per language, so the built-in texts of MUI components (table
 * pagination and similar) follow the language of the user.
 */
const themes: Record<Locale, Theme> = {
    cs: responsiveFontSizes(createTheme(themeOptions, csCZ), {
        variants: ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
    }),
    en: responsiveFontSizes(createTheme(themeOptions, enUS), {
        variants: ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
    }),
};

const isLocale = (value: unknown): value is Locale =>
    typeof value === 'string' && value in themes;

/**
 * `withApp` runs outside of the Inertia page context and only sees the first
 * page, so the theme follows the language shared with every page through the
 * router `navigate` event. Saving a new language in the profile therefore
 * switches the MUI texts and `<html lang>` at once, without a page reload (a
 * reload would also lose the flash message of the response).
 */
function LocaleThemeProvider({
    initialLocale,
    initialMode,
    children,
}: {
    initialLocale: Locale;
    initialMode: ColorScheme;
    children: ReactNode;
}) {
    const [locale, setLocale] = useState<Locale>(initialLocale);

    useEffect(() => {
        const follow = (page: { props: { locale?: unknown } }) => {
            if (isLocale(page.props.locale)) {
                setLocale(page.props.locale);
                document.documentElement.lang = page.props.locale;
            }
        };

        // A form submit replaces the history entry and fires no `navigate`
        // event, so `success` is followed as well.
        const stopNavigate = router.on('navigate', (event) =>
            follow(event.detail.page),
        );
        const stopSuccess = router.on('success', (event) =>
            follow(event.detail.page),
        );

        return () => {
            stopNavigate();
            stopSuccess();
        };
    }, []);

    return (
        <ThemeProvider
            theme={themes[locale]}
            defaultMode={initialMode}
            storageManager={null}
        >
            <CssBaseline enableColorScheme />
            {children}
        </ThemeProvider>
    );
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: () => AppLayout,
    progress: {
        color: '#4B5563',
    },
    withApp: (app, { page }) => (
        <LocaleThemeProvider
            initialLocale={
                isLocale(page.props.locale) ? page.props.locale : 'cs'
            }
            initialMode={
                (page.props.active_color_scheme as ColorScheme | undefined) ??
                'light'
            }
        >
            {app}
        </LocaleThemeProvider>
    ),
});
