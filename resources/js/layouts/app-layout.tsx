import { Link, router, usePage } from '@inertiajs/react';
import MenuIcon from '@mui/icons-material/Menu';
import {
    AppBar,
    Box,
    Button,
    Divider,
    Drawer,
    IconButton,
    List,
    ListItem,
    ListItemButton,
    ListItemText,
    Toolbar,
    Typography,
} from '@mui/material';
import type { Theme } from '@mui/material/styles';
import { useColorScheme } from '@mui/material/styles';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import AppName from '@/components/app-name';
import {
    ColorSchemeButtonToggle,
    ColorSchemeIconToggle,
} from '@/components/color-scheme-toggle';
import { drawerLayoutQuery, useDrawerLayout } from '@/hooks/use-drawer-layout';
import type { TranslationKey } from '@/hooks/use-translation';
import { useTranslation } from '@/hooks/use-translation';
import { toolbarSx } from '@/layouts/app-bar-height';
import {
    calendar,
    home,
    logout,
    planCalendarEdit,
    planCalendarView,
} from '@/routes';
import { index as accounts } from '@/routes/accounts';
import { index as emailNotifications } from '@/routes/email-notifications';
import { index as planCategories } from '@/routes/plan-categories';
import { index as planImport } from '@/routes/plan-import';
import { index as reports } from '@/routes/reports';
import type { Permission } from '@/types';

type NavigationItem = {
    labelKey: TranslationKey;
    href: string;
    permission: Permission | null;
};

const navigationItems: NavigationItem[] = [
    {
        labelKey: 'nav.reports',
        href: reports().url,
        permission: null,
    },
    {
        labelKey: 'nav.calendar',
        href: calendar().url,
        permission: 'calendar.view',
    },
    {
        labelKey: 'nav.plan_calendar_view',
        href: planCalendarView().url,
        permission: 'plan-calendar.view',
    },
    {
        labelKey: 'nav.plan_calendar_edit',
        href: planCalendarEdit().url,
        permission: 'plan-calendar.edit',
    },
    {
        labelKey: 'nav.plan_categories',
        href: planCategories().url,
        permission: 'plan-categories.manage',
    },
    {
        labelKey: 'nav.import_plan',
        href: planImport().url,
        permission: 'plan-import.manage',
    },
    {
        labelKey: 'nav.email_notifications',
        href: emailNotifications().url,
        permission: 'email-notifications.manage',
    },
    {
        labelKey: 'nav.accounts',
        href: accounts().url,
        permission: 'accounts.manage',
    },
];

const drawerWidth = 280;

/**
 * Visibility of the hamburger and the horizontal navigation is switched with
 * CSS, so server rendered pages never flash the wrong navigation.
 */
const showInDrawerLayoutOnly = (theme: Theme) => ({
    display: 'none',
    [`@media ${drawerLayoutQuery(theme)}`]: { display: 'inline-flex' },
});

const hideInDrawerLayout = (theme: Theme) => ({
    [`@media ${drawerLayoutQuery(theme)}`]: { display: 'none' },
});

function isActive(currentUrl: string, href: string): boolean {
    const currentPath = currentUrl.split('?')[0];

    return currentPath === href || currentPath.startsWith(`${href}/`);
}

export default function AppLayout({ children }: { children?: ReactNode }) {
    const { url, props } = usePage();
    const { t } = useTranslation();
    const { auth } = props;
    const { user } = auth;
    const [drawerOpen, setDrawerOpen] = useState(false);
    const isDrawerLayout = useDrawerLayout();
    const { setMode } = useColorScheme();
    const activeColorScheme = props.active_color_scheme;

    useEffect(() => {
        setMode(activeColorScheme);
    }, [activeColorScheme, setMode]);

    if (user === null) {
        return (
            <>
                <AppBar
                    position="fixed"
                    color="default"
                    elevation={0}
                    sx={{ borderBottom: 1, borderColor: 'divider' }}
                >
                    <Toolbar
                        component="nav"
                        aria-label={t('nav.main_label')}
                        sx={toolbarSx}
                    >
                        <Typography
                            variant="h6"
                            component="span"
                            noWrap
                            sx={{ fontWeight: 700 }}
                        >
                            <AppName />
                        </Typography>
                    </Toolbar>
                </AppBar>
                <Toolbar sx={toolbarSx} />
                {children}
            </>
        );
    }

    const visibleItems = navigationItems.filter(
        (item) =>
            item.permission === null ||
            user.permissions.includes(item.permission),
    );
    const activeItem = visibleItems.find((item) => isActive(url, item.href));
    const isProfileActive = url.split('?')[0] === home().url;
    const closeDrawer = () => setDrawerOpen(false);
    const userGroup = user.permission_group ?? t('nav.no_group');

    return (
        <>
            <AppBar
                position="fixed"
                color="default"
                elevation={0}
                sx={{ borderBottom: 1, borderColor: 'divider' }}
            >
                <Toolbar
                    component="nav"
                    aria-label={t('nav.main_label')}
                    sx={[{ gap: 1 }, toolbarSx]}
                >
                    <IconButton
                        edge="start"
                        color="inherit"
                        aria-label={t('nav.open_menu')}
                        onClick={() => setDrawerOpen(true)}
                        sx={showInDrawerLayoutOnly}
                    >
                        <MenuIcon />
                    </IconButton>
                    <Typography
                        variant="h6"
                        component="span"
                        noWrap
                        sx={[
                            { fontWeight: 700, minWidth: 0 },
                            showInDrawerLayoutOnly,
                        ]}
                    >
                        {activeItem ? t(activeItem.labelKey) : <AppName />}
                    </Typography>
                    <Typography
                        variant="h6"
                        component="span"
                        sx={[
                            { mr: 1, fontWeight: 700, flexShrink: 0 },
                            hideInDrawerLayout,
                        ]}
                    >
                        <AppName />
                    </Typography>
                    <Box
                        role="tablist"
                        sx={[
                            {
                                flexGrow: 1,
                                minWidth: 0,
                                display: 'flex',
                                overflow: 'auto',
                            },
                            hideInDrawerLayout,
                        ]}
                    >
                        {visibleItems.map((item) => {
                            const current = item === activeItem;

                            return (
                                <Button
                                    key={item.href}
                                    LinkComponent={Link}
                                    href={item.href}
                                    role="tab"
                                    color="inherit"
                                    aria-selected={current}
                                    aria-current={current ? 'page' : undefined}
                                    sx={{
                                        flexShrink: 0,
                                        borderRadius: 0,
                                        borderBottom: 2,
                                        borderColor: current
                                            ? 'primary.main'
                                            : 'transparent',
                                    }}
                                >
                                    {t(item.labelKey)}
                                </Button>
                            );
                        })}
                    </Box>
                    <Box sx={[{ ml: 'auto' }, hideInDrawerLayout]}>
                        <ColorSchemeIconToggle />
                    </Box>
                    <Box
                        sx={[
                            {
                                display: 'flex',
                                alignItems: 'center',
                                flexShrink: 0,
                                gap: 1,
                            },
                            hideInDrawerLayout,
                        ]}
                    >
                        <Button
                            LinkComponent={Link}
                            href={home().url}
                            color="inherit"
                            aria-current={isProfileActive ? 'page' : undefined}
                            sx={{
                                flexDirection: 'column',
                                alignItems: 'flex-end',
                                textAlign: 'right',
                                textTransform: 'none',
                                borderRadius: 0,
                                borderBottom: 2,
                                borderColor: isProfileActive
                                    ? 'primary.main'
                                    : 'transparent',
                            }}
                        >
                            <Typography
                                variant="body2"
                                component="span"
                                sx={{ fontWeight: 500 }}
                            >
                                {user.name} {user.surname}
                            </Typography>
                            <Typography
                                variant="caption"
                                component="span"
                                sx={{ color: 'text.secondary' }}
                            >
                                {userGroup}
                            </Typography>
                        </Button>
                        <Button
                            color="inherit"
                            onClick={() => router.post(logout().url)}
                        >
                            {t('common.log_out')}
                        </Button>
                    </Box>
                </Toolbar>
            </AppBar>
            <Toolbar sx={toolbarSx} />
            <Drawer
                anchor="left"
                open={drawerOpen && isDrawerLayout}
                onClose={closeDrawer}
                slotProps={{
                    paper: { sx: { width: drawerWidth, maxWidth: '85vw' } },
                }}
            >
                <Box
                    component="nav"
                    aria-label={t('nav.main_label')}
                    sx={{
                        display: 'flex',
                        flexDirection: 'column',
                        height: '100%',
                    }}
                >
                    <ListItemButton
                        LinkComponent={Link}
                        href={home().url}
                        selected={isProfileActive}
                        aria-current={isProfileActive ? 'page' : undefined}
                        onClick={closeDrawer}
                        sx={{
                            flexGrow: 0,
                            flexDirection: 'column',
                            alignItems: 'flex-start',
                            px: 2,
                            py: 1.5,
                        }}
                    >
                        <Typography
                            variant="subtitle1"
                            component="span"
                            sx={{ fontWeight: 700 }}
                        >
                            {user.name} {user.surname}
                        </Typography>
                        <Typography
                            variant="body2"
                            component="span"
                            sx={{ color: 'text.secondary' }}
                        >
                            {userGroup}
                        </Typography>
                    </ListItemButton>
                    <Divider />
                    <List sx={{ flexGrow: 1, overflowY: 'auto' }}>
                        {visibleItems.map((item) => (
                            <ListItem key={item.href} disablePadding>
                                <ListItemButton
                                    LinkComponent={Link}
                                    href={item.href}
                                    selected={item === activeItem}
                                    aria-current={
                                        item === activeItem ? 'page' : undefined
                                    }
                                    onClick={closeDrawer}
                                    sx={{ minHeight: 48 }}
                                >
                                    <ListItemText primary={t(item.labelKey)} />
                                </ListItemButton>
                            </ListItem>
                        ))}
                    </List>
                    <Divider />
                    <Box
                        sx={{
                            display: 'flex',
                            flexDirection: 'column',
                            gap: 1,
                            p: 1.5,
                        }}
                    >
                        <ColorSchemeButtonToggle />
                        <Button
                            variant="outlined"
                            fullWidth
                            onClick={() => {
                                closeDrawer();
                                router.post(logout().url);
                            }}
                            sx={{ minHeight: 48 }}
                        >
                            {t('common.log_out')}
                        </Button>
                    </Box>
                </Box>
            </Drawer>
            {children}
        </>
    );
}
