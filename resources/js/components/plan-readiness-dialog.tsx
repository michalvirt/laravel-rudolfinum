import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import {
    Button,
    DialogActions,
    DialogContent,
    DialogTitle,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from '@mui/material';
import ResponsiveDialog from '@/components/responsive-dialog';
import { useTranslation } from '@/hooks/use-translation';
import type { PlanDay, PlanEvent, PlanStaffMember } from '@/types';

/**
 * Date as shown on the plan calendar (`10.11.`), taken from the date string so
 * a timezone cannot move it to the previous day.
 */
function formatPlanDate(date: string): string {
    const [, month, day] = date.split('-');

    return `${day}.${month}.`;
}

/**
 * One line per event that has a title or a sheet comment, so the two columns
 * stay aligned when a day has several events. A day with nothing to show is blank.
 */
function eventLines(events: PlanEvent[]): {
    title: string;
    description: string;
} {
    const lines = events.filter((event) => {
        const title = event.name?.trim() ?? '';
        const description = event.comment?.trim() ?? '';

        return title !== '' || description !== '';
    });

    const join = (values: string[]): string =>
        values.every((value) => value === '') ? '' : values.join('\n');

    return {
        title: join(lines.map((event) => event.name?.trim() ?? '')),
        description: join(lines.map((event) => event.comment?.trim() ?? '')),
    };
}

/**
 * Staff who marked at least one day of this month as ready to work, in the
 * order the assignment lists already use (surname, then name).
 */
function operatorsReadyThisMonth(
    staff: PlanStaffMember[],
    days: PlanDay[],
): PlanStaffMember[] {
    const readyIds = new Set(days.flatMap((day) => day.availableUserIds));

    return staff.filter((member) => readyIds.has(member.id));
}

/**
 * Every day of the month, with the titles and sheet comments of that day's
 * events and a green mark for each person who is ready to work that day.
 */
export default function PlanReadinessDialog({
    open,
    monthLabel,
    days,
    staff,
    onClose,
}: {
    open: boolean;
    monthLabel: string;
    days: PlanDay[];
    staff: PlanStaffMember[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const operators = operatorsReadyThisMonth(staff, days);

    return (
        <ResponsiveDialog
            open={open}
            onClose={onClose}
            maxWidth="xl"
            sx={{
                '& .MuiDialog-paper': {
                    height: { sm: 'calc(100% - 64px)' },
                },
            }}
        >
            <DialogTitle>
                {t('plan_edit.who_is_ready_in', { month: monthLabel })}
            </DialogTitle>
            <DialogContent
                sx={{
                    display: 'flex',
                    flexDirection: 'column',
                    gap: 1.5,
                    overflow: 'hidden',
                }}
            >
                {operators.length === 0 && (
                    <Typography variant="body2" color="text.secondary">
                        {t('plan_edit.nobody_ready')}
                    </Typography>
                )}
                <TableContainer sx={{ flex: '1 1 auto', minHeight: 0 }}>
                    <Table
                        stickyHeader
                        size="small"
                        data-testid="plan-readiness-table"
                        aria-label={t('plan_edit.who_is_ready_in', {
                            month: monthLabel,
                        })}
                    >
                        <TableHead>
                            <TableRow>
                                <TableCell>{t('plan_edit.date')}</TableCell>
                                <TableCell>{t('plan_edit.day')}</TableCell>
                                <TableCell>
                                    {t('plan_edit.event_title')}
                                </TableCell>
                                {/*
                                <TableCell>
                                    {t('plan_edit.description')}
                                </TableCell>
                                */}
                                {operators.map((member) => (
                                    <TableCell
                                        key={member.id}
                                        align="center"
                                        sx={{
                                            minWidth: 96,
                                            maxWidth: 140,
                                            verticalAlign: 'bottom',
                                            lineHeight: 1.2,
                                        }}
                                    >
                                        {member.name} {member.surname}
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {days.map((day) => {
                                const lines = eventLines(day.events);
                                const dateLabel = formatPlanDate(day.date);

                                return (
                                    <TableRow
                                        key={day.date}
                                        hover
                                        sx={{
                                            ...(day.isWeekend && {
                                                bgcolor: 'action.hover',
                                            }),
                                        }}
                                    >
                                        <TableCell
                                            sx={{
                                                whiteSpace: 'nowrap',
                                                verticalAlign: 'top',
                                                fontWeight: day.isToday
                                                    ? 700
                                                    : undefined,
                                            }}
                                        >
                                            {dateLabel}
                                        </TableCell>
                                        <TableCell
                                            data-testid={`readiness-day-${day.date}`}
                                            sx={{
                                                whiteSpace: 'nowrap',
                                                verticalAlign: 'top',
                                            }}
                                        >
                                            {day.weekday}
                                        </TableCell>
                                        <TableCell
                                            data-testid={`readiness-title-${day.date}`}
                                            sx={{
                                                whiteSpace: 'pre-line',
                                                verticalAlign: 'top',
                                                minWidth: 160,
                                            }}
                                        >
                                            {lines.title}
                                        </TableCell>
                                        {/*
                                        <TableCell
                                            data-testid={`readiness-description-${day.date}`}
                                            sx={{
                                                whiteSpace: 'pre-line',
                                                verticalAlign: 'top',
                                                minWidth: 160,
                                            }}
                                        >
                                            {lines.description}
                                        </TableCell>
                                        */}
                                        {operators.map((member) => {
                                            const ready =
                                                day.availableUserIds.includes(
                                                    member.id,
                                                );
                                            const name = `${member.name} ${member.surname}`;

                                            return (
                                                <TableCell
                                                    key={member.id}
                                                    align="center"
                                                    sx={{
                                                        verticalAlign: 'top',
                                                    }}
                                                >
                                                    {ready && (
                                                        <CheckCircleIcon
                                                            color="success"
                                                            fontSize="small"
                                                            titleAccess={t(
                                                                'plan_edit.ready_mark',
                                                                {
                                                                    name,
                                                                    date: dateLabel,
                                                                },
                                                            )}
                                                            data-testid={`readiness-${day.date}-${member.id}`}
                                                        />
                                                    )}
                                                </TableCell>
                                            );
                                        })}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </TableContainer>
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>{t('common.close')}</Button>
            </DialogActions>
        </ResponsiveDialog>
    );
}
