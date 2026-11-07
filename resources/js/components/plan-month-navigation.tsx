import { Link } from '@inertiajs/react';
import ChevronLeftIcon from '@mui/icons-material/ChevronLeft';
import ChevronRightIcon from '@mui/icons-material/ChevronRight';
import { IconButton, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';
import TodayButton from '@/components/today-button';
import { useTranslation } from '@/hooks/use-translation';
import { stickyBelowAppBarSx } from '@/layouts/app-bar-height';
import type { PlanMonth } from '@/types';

/**
 * Month title with the previous and next arrows, and the page actions with the
 * "Today" button. On phones the actions get their own row under the title, from
 * `sm` up everything sits in one row. Page-specific controls (switches, filter,
 * export) go into `actions`; they wrap when they do not fit.
 *
 * With `sticky` (the edit page) a compact bar with the arrows, the month and
 * "Today" stays under the app bar while the page scrolls, and the `actions`
 * follow below it. The bar is a direct child of the page container, which is
 * what lets it stick.
 */
export default function PlanMonthNavigation({
    calendar,
    hrefFor,
    actions,
    sticky = false,
}: {
    calendar: Pick<
        PlanMonth,
        'month' | 'monthLabel' | 'previousMonth' | 'nextMonth' | 'currentMonth'
    >;
    hrefFor: (month?: string) => string;
    actions?: ReactNode;
    sticky?: boolean;
}) {
    const { t } = useTranslation();
    const todayButton = (
        <TodayButton
            href={hrefFor()}
            disabled={calendar.month === calendar.currentMonth}
            sx={{
                minHeight: 44,
                minWidth: sticky ? 72 : 88,
                flexGrow: { xs: sticky ? 0 : 1, sm: 0 },
            }}
        />
    );

    const monthControls = (
        <Stack
            direction="row"
            spacing={0.5}
            useFlexGap
            sx={{ alignItems: 'center', minWidth: 0 }}
        >
            <IconButton
                size={sticky ? 'medium' : 'large'}
                LinkComponent={Link}
                href={hrefFor(calendar.previousMonth)}
                aria-label={t('common.previous_month')}
            >
                <ChevronLeftIcon />
            </IconButton>
            <Typography
                variant={sticky ? 'h6' : 'h5'}
                component="h1"
                sx={{
                    flex: { xs: 1, sm: '0 1 auto' },
                    minWidth: 0,
                    px: { sm: 1 },
                    textAlign: 'center',
                    overflowWrap: 'anywhere',
                }}
            >
                {calendar.monthLabel}
            </Typography>
            <IconButton
                size={sticky ? 'medium' : 'large'}
                LinkComponent={Link}
                href={hrefFor(calendar.nextMonth)}
                aria-label={t('common.next_month')}
            >
                <ChevronRightIcon />
            </IconButton>
        </Stack>
    );

    if (sticky) {
        return (
            <>
                <Stack
                    direction="row"
                    spacing={1}
                    data-testid="sticky-action-bar"
                    sx={[
                        stickyBelowAppBarSx,
                        {
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            mb: 1,
                            py: 0.5,
                            bgcolor: 'background.default',
                            borderBottom: 1,
                            borderColor: 'divider',
                            '& > :first-child': { flex: 1, minWidth: 0 },
                        },
                    ]}
                >
                    {monthControls}
                    {todayButton}
                </Stack>
                {actions && (
                    <Stack
                        direction="row"
                        spacing={1}
                        useFlexGap
                        data-part="actions"
                        sx={{ alignItems: 'center', flexWrap: 'wrap', mb: 2 }}
                    >
                        {actions}
                    </Stack>
                )}
            </>
        );
    }

    return (
        <Stack
            direction={{ xs: 'column', sm: 'row' }}
            spacing={1}
            useFlexGap
            sx={{
                mb: 2,
                alignItems: { xs: 'stretch', sm: 'center' },
                justifyContent: 'space-between',
            }}
        >
            {monthControls}
            <Stack
                direction="row"
                spacing={1}
                useFlexGap
                data-part="actions"
                sx={{
                    alignItems: 'center',
                    justifyContent: { sm: 'flex-end' },
                    flexWrap: 'wrap',
                    minWidth: 0,
                }}
            >
                {actions}
                {todayButton}
            </Stack>
        </Stack>
    );
}
