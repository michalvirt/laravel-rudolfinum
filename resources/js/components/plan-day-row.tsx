import { Box, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';
import { attentionBackground } from '@/components/attention-sx';
import { PlanCategoryChip } from '@/components/plan-object-chip';
import { planCalendarLandscapeMedia as landscape } from '@/hooks/use-plan-calendar-landscape';
import type { PlanCategory, PlanDay } from '@/types';

/**
 * Width of the date part when the three parts sit side by side.
 */
const datePartWidth = 152;

const formatDate = (date: string): string => {
    const [, month, day] = date.split('-');

    return `${day}.${month}.`;
};

const categoriesOf = (day: PlanDay): PlanCategory[] => {
    const categories = new Map<string, PlanCategory>();

    day.events
        .flatMap((event) => event.objects)
        .forEach((object) => {
            categories.set(object.category.id, object.category);
        });

    return [...categories.values()];
};

/**
 * The list of the days. On phones and portrait tablets every day is its own
 * card, in landscape and on desktop the days are rows of one bordered list.
 */
export function PlanDayList({ children }: { children: ReactNode }) {
    return (
        <Box
            component="ol"
            sx={{
                m: 0,
                p: 0,
                display: 'flex',
                flexDirection: 'column',
                gap: 1.5,
                [landscape]: {
                    gap: 0,
                    border: 1,
                    borderColor: 'divider',
                    borderRadius: 1,
                    bgcolor: 'background.paper',
                    overflow: 'hidden',
                },
            }}
        >
            {children}
        </Box>
    );
}

/**
 * A day of the plan calendar in three parts: (1) date, weekday, categories and
 * the `dateAction`, (2) and (3) the events, which bring their own event and
 * staff parts (see `PlanEventRow`).
 *
 * Portrait: one card per day, the date part on a subtle background on top.
 * Landscape: the date part is a narrow column on the left of the events.
 * A day without `children` is a single compact line.
 */
export default function PlanDayRow({
    day,
    highlighted = false,
    showCategories = true,
    dateAction,
    children,
}: {
    day: PlanDay;
    highlighted?: boolean;
    showCategories?: boolean;
    dateAction?: ReactNode;
    children?: ReactNode;
}) {
    const hasEvents = Boolean(children);
    const categories = showCategories ? categoriesOf(day) : [];

    return (
        <Box
            component="li"
            aria-current={day.isToday ? 'date' : undefined}
            data-testid="plan-day-row"
            sx={{
                listStyle: 'none',
                display: 'grid',
                gridTemplateColumns: 'minmax(0, 1fr)',
                bgcolor: 'background.paper',
                border: 1,
                borderColor: 'divider',
                borderRadius: 1,
                overflow: 'hidden',
                ...(highlighted && { bgcolor: attentionBackground }),
                [landscape]: {
                    gridTemplateColumns: hasEvents
                        ? `${datePartWidth}px minmax(0, 1fr)`
                        : 'minmax(0, 1fr)',
                    columnGap: 2,
                    minHeight: 56,
                    px: 2,
                    py: 1,
                    alignItems: 'start',
                    bgcolor: 'transparent',
                    border: 0,
                    borderBottom: 1,
                    borderColor: 'divider',
                    borderRadius: 0,
                    '&:last-of-type': { borderBottom: 0 },
                    ...(day.isWeekend && { bgcolor: 'action.hover' }),
                    ...(highlighted && { bgcolor: attentionBackground }),
                },
            }}
        >
            <Box
                data-part="date"
                sx={{
                    display: 'grid',
                    gridTemplateColumns: 'minmax(0, 1fr) auto',
                    gridTemplateAreas: '"date action" "categories categories"',
                    alignItems: 'center',
                    columnGap: 1,
                    px: 1.5,
                    py: 0.5,
                    bgcolor: day.isWeekend ? 'action.selected' : 'action.hover',
                    ...(hasEvents && {
                        borderBottom: 1,
                        borderColor: 'divider',
                    }),
                    [landscape]: {
                        gridTemplateColumns: hasEvents
                            ? 'minmax(0, 1fr)'
                            : 'auto auto minmax(0, 1fr)',
                        gridTemplateAreas: hasEvents
                            ? '"date" "categories" "action"'
                            : '"date categories action"',
                        justifyItems: 'start',
                        px: 0,
                        py: 0,
                        bgcolor: 'transparent',
                        borderBottom: 0,
                    },
                }}
            >
                <Typography
                    variant="body1"
                    sx={{
                        gridArea: 'date',
                        py: 0.5,
                        fontWeight: day.isToday ? 700 : 400,
                        color: day.isToday
                            ? 'primary.main'
                            : day.isWeekend
                              ? 'text.secondary'
                              : 'text.primary',
                        ...(day.isToday && { textDecoration: 'underline' }),
                    }}
                >
                    {formatDate(day.date)}{' '}
                    <Box component="span" sx={{ ml: 0.5 }}>
                        {day.weekday.charAt(0).toUpperCase() +
                            day.weekday.charAt(1)}
                    </Box>
                </Typography>
                {categories.length > 0 && (
                    <Stack
                        direction="row"
                        useFlexGap
                        data-part="categories"
                        sx={{
                            gridArea: 'categories',
                            flexWrap: 'wrap',
                            gap: 0.5,
                            minWidth: 0,
                            pb: 0.5,
                        }}
                    >
                        {categories.map((category) => (
                            <PlanCategoryChip
                                key={category.id}
                                category={category}
                            />
                        ))}
                    </Stack>
                )}
                {dateAction && (
                    <Box sx={{ gridArea: 'action', minWidth: 0 }}>
                        {dateAction}
                    </Box>
                )}
            </Box>
            {hasEvents && (
                <Box
                    data-part="events"
                    sx={{
                        minWidth: 0,
                        px: 1.5,
                        py: 1.5,
                        [landscape]: { p: 0 },
                    }}
                >
                    {children}
                </Box>
            )}
        </Box>
    );
}
