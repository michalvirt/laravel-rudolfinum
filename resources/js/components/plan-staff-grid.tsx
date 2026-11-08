import { Box, Typography } from '@mui/material';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { planCalendarLandscapeMedia as landscape } from '@/hooks/use-plan-calendar-landscape';
import { type TranslationKey, useTranslation } from '@/hooks/use-translation';
import type { PlanAssignmentField } from '@/types';

/**
 * Width of the staff part next to the event in landscape, as a share of the
 * row. `PlanEventRow` limits it to `staffMaxWidth`.
 */
const staffShare = '45%';

/**
 * Width of the row label column ("Operators", "Engineers") in the wide staff grid.
 */
const rowLabelWidth = 72;

const gridGap = 8;

/**
 * Width of the staff grid below which the entries stack and above which the
 * name of an entry sits next to its label instead of above it.
 */
const inlineLabelMinWidth = 260;

type StaffRowId = 'operators' | 'engineers';

const rowLabelKeys = {
    operators: 'plan_staff.operators',
    engineers: 'plan_staff.engineers',
} as const satisfies Record<StaffRowId, TranslationKey>;

const fieldLabelKeys = {
    operators: 'plan_staff.operator',
    engineers: 'plan_staff.engineer',
} as const satisfies Record<StaffRowId, TranslationKey>;

export const assignmentRows: {
    id: StaffRowId;
    fields: { field: PlanAssignmentField; n: '1' | '2' | '3' }[];
}[] = [
    {
        id: 'operators',
        fields: [
            { field: 'operator_1', n: '1' },
            { field: 'operator_2', n: '2' },
            { field: 'operator_3', n: '3' },
        ],
    },
    {
        id: 'engineers',
        fields: [
            { field: 'engineer_1', n: '1' },
            { field: 'engineer_2', n: '2' },
            { field: 'engineer_3', n: '3' },
        ],
    },
];

/**
 * The people of an event: the operators first, the engineers below them.
 *
 * The grid answers to its own width (a container query), so it fits any part
 * of the row. When it is wide enough (`columnMinWidth` for each of the three
 * entries of a row) every row is a line of three columns. Otherwise the
 * entries stack, each one full width. With `showFieldLabels` every stacked
 * entry shows its label ("Operator 1"), with `isFieldEmpty` the empty entries
 * are left out while stacked (the first entry of an empty row stays, so the
 * row still shows that nobody is assigned).
 */
export function PlanStaffGrid({
    renderField,
    showRowLabels = false,
    showFieldLabels = false,
    showEngineers = true,
    columnMinWidth = 110,
    isFieldEmpty,
}: {
    renderField: (field: PlanAssignmentField, label: string) => ReactNode;
    showRowLabels?: boolean;
    showFieldLabels?: boolean;
    showEngineers?: boolean;
    columnMinWidth?: number;
    isFieldEmpty?: (field: PlanAssignmentField) => boolean;
}) {
    const { t } = useTranslation();
    const wideMinWidth =
        (showRowLabels ? rowLabelWidth + gridGap : 0) +
        3 * columnMinWidth +
        2 * gridGap;
    const wide = `@container (min-width: ${wideMinWidth}px)`;
    const inline = `@container (min-width: ${inlineLabelMinWidth}px)`;
    const stacked = `@container (max-width: ${wideMinWidth - 1}px)`;

    return (
        <Box sx={{ containerType: 'inline-size' }}>
            <Box
                data-part="staff-grid"
                sx={{
                    display: 'grid',
                    gridTemplateColumns: 'minmax(0, 1fr)',
                    gap: 0.5,
                    [wide]: {
                        gridTemplateColumns: `${showRowLabels ? `${rowLabelWidth}px ` : ''}repeat(3, minmax(0, 1fr))`,
                        gap: `${gridGap}px`,
                    },
                }}
            >
                {assignmentRows
                    .filter((row) => showEngineers || row.id !== 'engineers')
                    .map((row, rowIndex) => {
                        const rowLabel = t(rowLabelKeys[row.id]);
                        const isRowEmpty =
                            isFieldEmpty !== undefined &&
                            row.fields.every(({ field }) =>
                                isFieldEmpty(field),
                            );

                        return (
                            <Fragment key={row.id}>
                                {showRowLabels && (
                                    <Typography
                                        variant="caption"
                                        sx={{
                                            color: 'inherit',
                                            opacity: 0.7,
                                            lineHeight: 'inherit',
                                            fontWeight: 500,
                                            ...(rowIndex > 0 && {
                                                mt: 0.5,
                                            }),
                                            [stacked]: {
                                                gridColumn: '1 / -1',
                                            },
                                            [wide]: { mt: 0 },
                                        }}
                                    >
                                        {rowLabel}
                                    </Typography>
                                )}
                                {row.fields.map(({ field, n }, index) => {
                                    const label = t(fieldLabelKeys[row.id], {
                                        n,
                                    });

                                    return (
                                        <Box
                                            key={field}
                                            sx={{
                                                minWidth: 0,
                                                [stacked]: {
                                                    display:
                                                        isFieldEmpty?.(
                                                            field,
                                                        ) === true &&
                                                        !(
                                                            isRowEmpty &&
                                                            index === 0
                                                        )
                                                            ? 'none'
                                                            : 'flex',
                                                    flexDirection: 'column',
                                                    [inline]: {
                                                        flexDirection: 'row',
                                                        columnGap: 1,
                                                        alignItems: 'baseline',
                                                    },
                                                },
                                            }}
                                        >
                                            {showFieldLabels && (
                                                <Typography
                                                    variant="caption"
                                                    sx={{
                                                        color: 'inherit',
                                                        opacity: 0.7,
                                                        lineHeight: 'inherit',
                                                        flex: '0 0 auto',
                                                        [inline]: {
                                                            width: 80,
                                                        },
                                                        [wide]: {
                                                            display: 'none',
                                                        },
                                                    }}
                                                >
                                                    {label}
                                                </Typography>
                                            )}
                                            <Box sx={{ minWidth: 0, flex: 1 }}>
                                                {renderField(field, label)}
                                            </Box>
                                        </Box>
                                    );
                                })}
                            </Fragment>
                        );
                    })}
            </Box>
        </Box>
    );
}

/**
 * The event and its people. Portrait: the event with the staff under it,
 * separated by a divider. Landscape: side by side, the event takes the
 * remaining width and the staff part up to `staffMaxWidth` (never more than
 * 45% of the row). Without `staff` only the event is shown.
 */
export function PlanEventRow({
    staff,
    staffMaxWidth = 480,
    children,
}: {
    staff?: ReactNode;
    staffMaxWidth?: number;
    children: ReactNode;
}) {
    if (!staff) {
        return <Box sx={{ minWidth: 0 }}>{children}</Box>;
    }

    return (
        <Box
            sx={{
                display: 'grid',
                gridTemplateColumns: 'minmax(0, 1fr)',
                rowGap: 1,
                [landscape]: {
                    gridTemplateColumns: `minmax(0, 1fr) minmax(0, min(${staffMaxWidth}px, ${staffShare}))`,
                    columnGap: 2,
                    alignItems: 'start',
                },
            }}
        >
            <Box data-part="event" sx={{ minWidth: 0 }}>
                {children}
            </Box>
            <Box
                data-part="staff"
                sx={{
                    minWidth: 0,
                    borderTop: 1,
                    borderColor: 'divider',
                    pt: 1,
                    [landscape]: { borderTop: 0, pt: 0 },
                }}
            >
                {staff}
            </Box>
        </Box>
    );
}
