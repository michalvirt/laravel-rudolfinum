import { Head, router, usePage } from '@inertiajs/react';
import { Alert, Box, Button, Divider, Stack, Typography } from '@mui/material';
import { useState } from 'react';
import updateAvailability from '@/actions/App/Http/Controllers/PlanCalendarAvailabilityController';
import acknowledgeChange from '@/actions/App/Http/Controllers/PlanEventChangeAcknowledgementController';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashSnackbar from '@/components/flash-snackbar';
import PageContainer from '@/components/page-container';
import PlanDayRow, { PlanDayList } from '@/components/plan-day-row';
import PlanEventsFilterToggle from '@/components/plan-events-filter-toggle';
import PlanExportMenu from '@/components/plan-export-menu';
import PlanMonthNavigation from '@/components/plan-month-navigation';
import PlanObjectChip from '@/components/plan-object-chip';
import { PlanEventRow, PlanStaffGrid } from '@/components/plan-staff-grid';
import ReadyToWorkCheckbox from '@/components/ready-to-work';
import { useTranslation } from '@/hooks/use-translation';
import { planCalendarView } from '@/routes';
import type {
    PlanAssignmentField,
    PlanDay,
    PlanEvent,
    PlanEventsFilter,
    PlanMonth,
    PlanStaffMember,
} from '@/types';

type PlanCalendarViewProps = PlanMonth & {
    staff: PlanStaffMember[];
    eventsFilter: PlanEventsFilter;
    eventsFilterFallback: boolean;
};

const setAvailability = (
    day: PlanDay,
    userId: string,
    available: boolean,
): void => {
    router
        .optimistic<{ days: PlanDay[] }>((props) => ({
            days: props.days.map((item) =>
                item.date === day.date
                    ? {
                          ...item,
                          myEventNames: available ? item.myEventNames : [],
                          availableUserIds: available
                              ? [
                                    ...item.availableUserIds.filter(
                                        (id) => id !== userId,
                                    ),
                                    userId,
                                ]
                              : item.availableUserIds.filter(
                                    (id) => id !== userId,
                                ),
                      }
                    : item,
            ),
        }))
        .put(
            updateAvailability().url,
            { date: day.date, available },
            { preserveScroll: true },
        );
};

const formatLongDate = (day: PlanDay): string => {
    const [year, month, dayOfMonth] = day.date.split('-');

    return `${day.weekday} ${dayOfMonth}.${month}.${year}`;
};

const acknowledgeEventChange = (event: PlanEvent): void => {
    router.post(acknowledgeChange(event.id).url, {}, { preserveScroll: true });
};

const hasEngineers = (event: PlanEvent): boolean =>
    Object.entries(event.assignments).some(
        ([field, userId]) => field.startsWith('engineer_') && userId !== null,
    );

const showsOriginalText = (event: PlanEvent): boolean =>
    event.showOriginalText && event.name !== null && event.name !== '';

export default function PlanCalendarView({
    staff,
    eventsFilter,
    eventsFilterFallback,
    ...calendar
}: PlanCalendarViewProps) {
    const { user } = usePage().props.auth;
    const { t } = useTranslation();
    const [dayToDeselect, setDayToDeselect] = useState<PlanDay | null>(null);
    const staffNames = new Map(
        staff.map((member) => [member.id, `${member.name} ${member.surname}`]),
    );

    const staffNameOf = (
        event: PlanEvent,
        field: PlanAssignmentField,
    ): string | undefined => {
        const userId = event.assignments[field];

        return userId === null ? undefined : staffNames.get(userId);
    };

    return (
        <>
            <Head title={t('nav.plan_calendar_view')} />
            <PageContainer>
                <PlanMonthNavigation
                    calendar={calendar}
                    hrefFor={(month) =>
                        planCalendarView(
                            month ? { query: { month } } : undefined,
                        ).url
                    }
                    actions={
                        <>
                            <PlanEventsFilterToggle value={eventsFilter} />
                            <PlanExportMenu month={calendar.month} />
                        </>
                    }
                />

                {eventsFilter === 'mine' && eventsFilterFallback && (
                    <Alert severity="info" sx={{ mb: 2 }}>
                        {t('plan_view.empty_mine')}
                    </Alert>
                )}

                <PlanDayList>
                    {calendar.days.map((day) => (
                        <PlanDayRow
                            key={day.date}
                            day={day}
                            showCategories={false}
                            highlighted={day.events.some(
                                (event) => event.awaitsChangeAcknowledgement,
                            )}
                            dateAction={
                                user && (
                                    <ReadyToWorkCheckbox
                                        disabled={day.date < calendar.today}
                                        checked={day.availableUserIds.includes(
                                            user.id,
                                        )}
                                        onChange={(checked) => {
                                            if (checked) {
                                                setAvailability(
                                                    day,
                                                    user.id,
                                                    true,
                                                );
                                            } else {
                                                setDayToDeselect(day);
                                            }
                                        }}
                                    />
                                )
                            }
                        >
                            {day.events.length > 0 && (
                                <Stack
                                    spacing={1.5}
                                    divider={<Divider flexItem />}
                                >
                                    {day.events.map((event) => (
                                        <PlanEventRow
                                            key={event.id}
                                            staff={
                                                calendar.staffVisible ? (
                                                    <PlanStaffGrid
                                                        showRowLabels
                                                        showFieldLabels
                                                        showEngineers={hasEngineers(
                                                            event,
                                                        )}
                                                        isFieldEmpty={(field) =>
                                                            staffNameOf(
                                                                event,
                                                                field,
                                                            ) === undefined
                                                        }
                                                        renderField={(
                                                            field,
                                                            label,
                                                        ) => {
                                                            const name =
                                                                staffNameOf(
                                                                    event,
                                                                    field,
                                                                );

                                                            return (
                                                                <Typography
                                                                    variant="body2"
                                                                    title={
                                                                        name
                                                                            ? `${label}: ${name}`
                                                                            : undefined
                                                                    }
                                                                    sx={{
                                                                        overflowWrap:
                                                                            'anywhere',
                                                                    }}
                                                                >
                                                                    {name ??
                                                                        (field.endsWith(
                                                                            '_1',
                                                                        )
                                                                            ? '-'
                                                                            : '\u00a0')}
                                                                </Typography>
                                                            );
                                                        }}
                                                    />
                                                ) : undefined
                                            }
                                        >
                                            <Stack spacing={0.5}>
                                                {showsOriginalText(event) && (
                                                    <Typography
                                                        variant="body2"
                                                        sx={{
                                                            overflowWrap:
                                                                'anywhere',
                                                        }}
                                                    >
                                                        {event.name}
                                                    </Typography>
                                                )}
                                                {event.awaitsChangeAcknowledgement && (
                                                    <Box>
                                                        <Button
                                                            size="small"
                                                            variant="outlined"
                                                            color="inherit"
                                                            onClick={() =>
                                                                acknowledgeEventChange(
                                                                    event,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'plan_view.acknowledge',
                                                            )}
                                                        </Button>
                                                    </Box>
                                                )}
                                                {event.objects.length > 0 && (
                                                    <Stack
                                                        direction="row"
                                                        useFlexGap
                                                        sx={{
                                                            alignItems:
                                                                'center',
                                                            flexWrap: 'wrap',
                                                            gap: 0.5,
                                                        }}
                                                    >
                                                        {event.objects.map(
                                                            (object) => (
                                                                <PlanObjectChip
                                                                    key={
                                                                        object.id
                                                                    }
                                                                    object={
                                                                        object
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </Stack>
                                                )}
                                            </Stack>
                                        </PlanEventRow>
                                    ))}
                                </Stack>
                            )}
                        </PlanDayRow>
                    ))}
                </PlanDayList>
            </PageContainer>
            {user && dayToDeselect && (
                <ConfirmDialog
                    title={t('plan_view.remove_availability', {
                        date: formatLongDate(dayToDeselect),
                    })}
                    confirmLabel={t('common.confirm')}
                    largeButtons
                    onConfirm={() => {
                        setAvailability(dayToDeselect, user.id, false);
                        setDayToDeselect(null);
                    }}
                    onClose={() => setDayToDeselect(null)}
                >
                    <Stack spacing={1.5} data-testid="deselect-dialog-content">
                        <Typography variant="body1">
                            {t('plan_view.remove_availability_body', {
                                date: formatLongDate(dayToDeselect),
                            })}
                        </Typography>
                        {dayToDeselect.myEventNames.length > 0 && (
                            <>
                                <Typography variant="body1">
                                    {t('plan_view.assigned', {
                                        count: dayToDeselect.myEventNames
                                            .length,
                                    })}
                                </Typography>
                                <Box
                                    component="ul"
                                    sx={{
                                        m: 0,
                                        pl: 3,
                                        overflowWrap: 'anywhere',
                                    }}
                                >
                                    {dayToDeselect.myEventNames.map(
                                        (name, index) => (
                                            <li key={index}>
                                                {name?.trim()
                                                    ? name
                                                    : t(
                                                          'plan_view.event_without_name',
                                                      )}
                                            </li>
                                        ),
                                    )}
                                </Box>
                                <Typography variant="body1">
                                    {t('plan_view.removed_from', {
                                        count: dayToDeselect.myEventNames
                                            .length,
                                    })}
                                </Typography>
                            </>
                        )}
                    </Stack>
                </ConfirmDialog>
            )}
            <FlashSnackbar autoHideDuration={6000} />
        </>
    );
}
