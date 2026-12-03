import { Head, Link } from '@inertiajs/react';
import ChevronLeftIcon from '@mui/icons-material/ChevronLeft';
import ChevronRightIcon from '@mui/icons-material/ChevronRight';
import { Box, Chip, IconButton, Paper, Stack, Typography } from '@mui/material';
import { useEffect, useRef } from 'react';
import PageContainer from '@/components/page-container';
import {
    PlanCategoryChip,
    wrappingLabelSx,
} from '@/components/plan-object-chip';
import { ReadyToWorkChip } from '@/components/ready-to-work';
import TodayButton from '@/components/today-button';
import {
    calendarGridMedia,
    calendarGridQuery,
} from '@/hooks/use-calendar-grid';
import { useTranslation } from '@/hooks/use-translation';
import { calendar } from '@/routes';
import type { PlanCategory } from '@/types';

type CalendarDay = {
    date: string;
    day: number;
    isCurrentMonth: boolean;
    isToday: boolean;
    /** The categories of the events of the day the signed-in user is assigned to, each once. */
    categories: PlanCategory[];
    /** Whether the signed-in user is assigned to any event of the day, even one without categories. */
    hasAssignedEvent: boolean;
    /** Whether the signed-in user marked the day as ready to work. */
    isReadyToWork: boolean;
};

type PlanCalendarProps = {
    month: string;
    monthLabel: string;
    previousMonth: string;
    nextMonth: string;
    currentMonth: string;
    weekdays: string[];
    weeks: CalendarDay[][];
};

/**
 * Whether a day has any chip to show, see `DayChips`.
 */
const hasChips = (day: CalendarDay): boolean =>
    day.categories.length > 0 || day.hasAssignedEvent || day.isReadyToWork;

/**
 * The chips of a day, wrapping onto more lines: the categories of the events of the user in their colors, the
 * same way the plan calendar shows them, or one universal "Služba" chip when the user has an event without any
 * category, and a "Ready to work" chip when the user marked the day. On a highlighted row the chips get a
 * readable background.
 */
function DayChips({
    day,
    highlighted = false,
}: {
    day: CalendarDay;
    highlighted?: boolean;
}) {
    const { t } = useTranslation();

    if (!hasChips(day)) {
        return null;
    }

    return (
        <Stack
            direction="row"
            useFlexGap
            data-part="categories"
            sx={{ flexWrap: 'wrap', gap: 0.5, minWidth: 0 }}
        >
            {day.categories.map((category) => (
                <PlanCategoryChip key={category.id} category={category} />
            ))}
            {day.categories.length === 0 && day.hasAssignedEvent && (
                <Chip
                    label={t('calendar.shift')}
                    size="small"
                    data-testid="calendar-shift-chip"
                    sx={{
                        ...wrappingLabelSx,
                        ...(highlighted && {
                            bgcolor: 'background.paper',
                            color: 'text.primary',
                        }),
                    }}
                />
            )}
            {day.isReadyToWork && <ReadyToWorkChip highlighted={highlighted} />}
        </Stack>
    );
}

/**
 * The 7-column month grid, used on landscape tablets and desktop.
 */
function CalendarGrid({
    weekdays,
    weeks,
}: Pick<PlanCalendarProps, 'weekdays' | 'weeks'>) {
    return (
        <Paper
            variant="outlined"
            data-testid="calendar-grid"
            sx={{
                display: 'none',
                [calendarGridMedia]: { display: 'block' },
            }}
        >
            <Box
                sx={{
                    display: 'grid',
                    gridTemplateColumns: 'repeat(7, 1fr)',
                }}
            >
                {weekdays.map((weekday) => (
                    <Typography
                        key={weekday}
                        variant="subtitle2"
                        sx={{
                            p: 1,
                            textAlign: 'center',
                            borderBottom: 1,
                            borderColor: 'divider',
                        }}
                    >
                        {weekday}
                    </Typography>
                ))}
                {weeks.flat().map((day) => (
                    <Box
                        key={day.date}
                        sx={{
                            minHeight: 96,
                            p: 1,
                            borderRight: 1,
                            borderBottom: 1,
                            borderColor: 'divider',
                            opacity: day.isCurrentMonth ? 1 : 0.4,
                            '&:nth-of-type(7n)': { borderRight: 0 },
                        }}
                    >
                        <Typography
                            variant="body2"
                            sx={{
                                display: 'inline-flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                width: 28,
                                height: 28,
                                borderRadius: '50%',
                                ...(day.isToday && {
                                    bgcolor: 'primary.main',
                                    color: 'primary.contrastText',
                                }),
                            }}
                        >
                            {day.day}
                        </Typography>
                        <Box sx={{ mt: 0.5 }}>
                            <DayChips day={day} />
                        </Box>
                    </Box>
                ))}
            </Box>
        </Paper>
    );
}

/**
 * Every day of the month as a compact one-line row, used on phones and on
 * portrait tablets. Today is highlighted and scrolled into view.
 */
function CalendarList({
    weekdays,
    weeks,
}: Pick<PlanCalendarProps, 'weekdays' | 'weeks'>) {
    const todayRef = useRef<HTMLLIElement>(null);
    const days = weeks
        .flat()
        .map((day, index) => ({ ...day, weekday: weekdays[index % 7] }))
        .filter((day) => day.isCurrentMonth);

    useEffect(() => {
        const today = todayRef.current;

        if (today === null) {
            return;
        }

        // Both layouts stay mounted. Scroll only while the list is actually
        // shown, including after a viewport change from the grid.
        const scrollTodayIntoView = (): void => {
            if (today.getClientRects().length === 0) {
                return;
            }

            today.scrollIntoView({ block: 'center' });
        };

        scrollTodayIntoView();

        const media = window.matchMedia(calendarGridQuery);
        media.addEventListener('change', scrollTodayIntoView);

        return () => {
            media.removeEventListener('change', scrollTodayIntoView);
        };
    }, []);

    return (
        <Paper
            variant="outlined"
            sx={{ [calendarGridMedia]: { display: 'none' } }}
        >
            <Box
                component="ol"
                data-testid="calendar-list"
                sx={{ listStyle: 'none', m: 0, p: 0 }}
            >
                {days.map((day) => (
                    <Box
                        component="li"
                        key={day.date}
                        ref={day.isToday ? todayRef : undefined}
                        aria-current={day.isToday ? 'date' : undefined}
                        sx={{
                            display: 'flex',
                            alignItems: 'center',
                            gap: 2,
                            minHeight: 48,
                            px: 2,
                            py: hasChips(day) ? 1 : 0,
                            scrollMarginTop: 72,
                            borderBottom: 1,
                            borderColor: 'divider',
                            '&:last-of-type': { borderBottom: 0 },
                            ...(day.isToday && {
                                bgcolor: 'primary.main',
                                color: 'primary.contrastText',
                            }),
                        }}
                    >
                        <Typography
                            variant="subtitle1"
                            component="span"
                            sx={{
                                width: 32,
                                textAlign: 'right',
                                fontWeight: 700,
                            }}
                        >
                            {day.day}
                        </Typography>
                        <Typography
                            variant="body1"
                            component="span"
                            sx={{
                                minWidth: 40,
                                ...(!day.isToday && {
                                    color: 'text.secondary',
                                }),
                            }}
                        >
                            {day.weekday}
                        </Typography>
                        <Box sx={{ flex: 1, minWidth: 0 }}>
                            <DayChips day={day} highlighted={day.isToday} />
                        </Box>
                    </Box>
                ))}
            </Box>
        </Paper>
    );
}

export default function Calendar({
    month,
    monthLabel,
    previousMonth,
    nextMonth,
    currentMonth,
    weekdays,
    weeks,
}: PlanCalendarProps) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('calendar.head_title')} />
            <PageContainer>
                <Stack
                    direction="row"
                    spacing={1}
                    useFlexGap
                    sx={{
                        mb: 2,
                        flexWrap: 'wrap',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                    }}
                >
                    <Stack
                        direction="row"
                        spacing={1}
                        sx={{ alignItems: 'center' }}
                    >
                        <IconButton
                            LinkComponent={Link}
                            href={
                                calendar({
                                    query: { month: previousMonth },
                                }).url
                            }
                            aria-label={t('common.previous_month')}
                        >
                            <ChevronLeftIcon />
                        </IconButton>
                        <Typography
                            variant="h5"
                            component="h1"
                            sx={{
                                minWidth: { xs: 140, sm: 180 },
                                textAlign: 'center',
                            }}
                        >
                            {monthLabel}
                        </Typography>
                        <IconButton
                            LinkComponent={Link}
                            href={calendar({ query: { month: nextMonth } }).url}
                            aria-label={t('common.next_month')}
                        >
                            <ChevronRightIcon />
                        </IconButton>
                    </Stack>
                    <TodayButton
                        href={calendar().url}
                        disabled={month === currentMonth}
                    />
                </Stack>

                <CalendarGrid weekdays={weekdays} weeks={weeks} />
                <CalendarList weekdays={weekdays} weeks={weeks} />
            </PageContainer>
        </>
    );
}
