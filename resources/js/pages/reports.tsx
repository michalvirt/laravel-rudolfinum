import { Form, Head, router } from '@inertiajs/react';
import AddIcon from '@mui/icons-material/Add';
import DragIndicatorIcon from '@mui/icons-material/DragIndicator';
import EditIcon from '@mui/icons-material/Edit';
import NotesIcon from '@mui/icons-material/Notes';
import {
    Box,
    Button,
    DialogActions,
    DialogContent,
    DialogTitle,
    IconButton,
    Stack,
    TextField,
} from '@mui/material';
import { useEffect, useState } from 'react';
import type { DragEvent, KeyboardEvent, ReactNode } from 'react';
import { update as updateAdmin } from '@/actions/App/Http/Controllers/ReportAdminController';
import { store, update } from '@/actions/App/Http/Controllers/ReportController';
import reorderReports from '@/actions/App/Http/Controllers/ReportOrderController';
import FlashSnackbar from '@/components/flash-snackbar';
import PageContainer from '@/components/page-container';
import PageHeader from '@/components/page-header';
import ResponsiveDialog from '@/components/responsive-dialog';
import ResponsiveTable from '@/components/responsive-table';
import type {
    ResponsiveTableAction,
    ResponsiveTableColumn,
} from '@/components/responsive-table';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/hooks/use-translation';

type ReportKind = 'bug' | 'feature';

type ReportStatus = 'todo' | 'in_progress' | 'waiting' | 'done' | 'rejected';

type ReportRow = {
    id: string;
    kind: ReportKind;
    title: string;
    description: string;
    author: string;
    status: ReportStatus;
    position: number;
    isOwn: boolean;
    admin_notes?: string | null;
};

type ReportsProps = {
    reports: ReportRow[];
    canManageReports: boolean;
};

type DialogState =
    | { type: 'create' }
    | { type: 'edit'; report: ReportRow }
    | { type: 'admin'; report: ReportRow };

const reportKinds: ReportKind[] = ['bug', 'feature'];

const reportStatuses: ReportStatus[] = [
    'todo',
    'in_progress',
    'waiting',
    'done',
    'rejected',
];

const kindLabelKeys: Record<ReportKind, TranslationKey> = {
    bug: 'enums.report_kind.bug',
    feature: 'enums.report_kind.feature',
};

const statusLabelKeys: Record<ReportStatus, TranslationKey> = {
    todo: 'enums.report_status.todo',
    in_progress: 'enums.report_status.in_progress',
    waiting: 'enums.report_status.waiting',
    done: 'enums.report_status.done',
    rejected: 'enums.report_status.rejected',
};

function moveItem<T>(items: T[], from: number, to: number): T[] {
    const next = [...items];
    const [moved] = next.splice(from, 1);

    next.splice(to, 0, moved);

    return next;
}

function ReportDialog({
    report,
    onClose,
}: {
    report: ReportRow | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formProps = report === null ? store.form() : update.form(report.id);

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="sm">
            <Form {...formProps} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {report === null
                                ? t('reports.add_title')
                                : t('reports.edit_title')}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <TextField
                                    select
                                    name="kind"
                                    label={t('reports.kind')}
                                    defaultValue={report?.kind ?? 'bug'}
                                    required
                                    error={Boolean(errors.kind)}
                                    helperText={errors.kind}
                                    slotProps={{
                                        select: { native: true },
                                        inputLabel: { shrink: true },
                                    }}
                                >
                                    {reportKinds.map((kind) => (
                                        <option key={kind} value={kind}>
                                            {t(kindLabelKeys[kind])}
                                        </option>
                                    ))}
                                </TextField>
                                <TextField
                                    name="title"
                                    label={t('reports.field_title')}
                                    defaultValue={report?.title ?? ''}
                                    autoComplete="off"
                                    autoFocus
                                    required
                                    error={Boolean(errors.title)}
                                    helperText={errors.title}
                                />
                                <TextField
                                    name="description"
                                    label={t('reports.description')}
                                    defaultValue={report?.description ?? ''}
                                    required
                                    multiline
                                    minRows={3}
                                    error={Boolean(errors.description)}
                                    helperText={errors.description}
                                />
                            </Stack>
                        </DialogContent>
                        <DialogActions>
                            <Button onClick={onClose}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="contained"
                                disabled={processing}
                            >
                                {report === null
                                    ? t('common.create')
                                    : t('common.save')}
                            </Button>
                        </DialogActions>
                    </>
                )}
            </Form>
        </ResponsiveDialog>
    );
}

function AdminDialog({
    report,
    onClose,
}: {
    report: ReportRow;
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="sm">
            <Form {...updateAdmin.form(report.id)} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>{t('reports.manage_title')}</DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <TextField
                                    select
                                    name="status"
                                    label={t('reports.status')}
                                    defaultValue={report.status}
                                    required
                                    error={Boolean(errors.status)}
                                    helperText={errors.status}
                                    slotProps={{
                                        select: { native: true },
                                        inputLabel: { shrink: true },
                                    }}
                                >
                                    {reportStatuses.map((status) => (
                                        <option key={status} value={status}>
                                            {t(statusLabelKeys[status])}
                                        </option>
                                    ))}
                                </TextField>
                                <TextField
                                    name="admin_notes"
                                    label={t('reports.admin_notes')}
                                    defaultValue={report.admin_notes ?? ''}
                                    multiline
                                    minRows={3}
                                    error={Boolean(errors.admin_notes)}
                                    helperText={errors.admin_notes}
                                />
                            </Stack>
                        </DialogContent>
                        <DialogActions>
                            <Button onClick={onClose}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="contained"
                                disabled={processing}
                            >
                                {t('common.save')}
                            </Button>
                        </DialogActions>
                    </>
                )}
            </Form>
        </ResponsiveDialog>
    );
}

export default function Reports({ reports, canManageReports }: ReportsProps) {
    const { t } = useTranslation();
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [orderedReports, setOrderedReports] = useState(reports);
    const [draggedId, setDraggedId] = useState<string | null>(null);
    const [overId, setOverId] = useState<string | null>(null);

    useEffect(() => setOrderedReports(reports), [reports]);

    const closeDialog = () => setDialog(null);

    const resetDrag = () => {
        setDraggedId(null);
        setOverId(null);
    };

    const saveOrder = (next: ReportRow[]) => {
        setOrderedReports(next);
        router.put(
            reorderReports().url,
            { reports: next.map((report) => report.id) },
            {
                preserveScroll: true,
                onError: () => setOrderedReports(reports),
            },
        );
    };

    const handleDrop = (dropEvent: DragEvent, targetId: string) => {
        dropEvent.preventDefault();

        const from = orderedReports.findIndex(
            (report) => report.id === draggedId,
        );
        const to = orderedReports.findIndex((report) => report.id === targetId);

        resetDrag();

        if (from !== -1 && to !== -1 && from !== to) {
            saveOrder(moveItem(orderedReports, from, to));
        }
    };

    const handleKeyDown = (keyEvent: KeyboardEvent, index: number) => {
        const step =
            keyEvent.key === 'ArrowUp' || keyEvent.key === 'ArrowLeft'
                ? -1
                : keyEvent.key === 'ArrowDown' || keyEvent.key === 'ArrowRight'
                  ? 1
                  : 0;
        const target = index + step;

        if (
            !keyEvent.altKey ||
            step === 0 ||
            target < 0 ||
            target >= orderedReports.length
        ) {
            return;
        }

        keyEvent.preventDefault();
        saveOrder(moveItem(orderedReports, index, target));
    };

    const dropTarget = (
        report: ReportRow,
        highlighted: boolean,
        content: ReactNode,
    ): ReactNode => {
        if (!canManageReports) {
            return content;
        }

        const isOver =
            highlighted && overId === report.id && draggedId !== report.id;

        return (
            <Box
                onDragOver={(dragEvent: DragEvent) => {
                    if (draggedId !== null) {
                        dragEvent.preventDefault();
                        dragEvent.dataTransfer.dropEffect = 'move';
                        setOverId(report.id);
                    }
                }}
                onDrop={(dragEvent: DragEvent) =>
                    handleDrop(dragEvent, report.id)
                }
                sx={{
                    borderRadius: 1,
                    outline: isOver ? '2px dashed' : 'none',
                    outlineColor: 'primary.main',
                    outlineOffset: 2,
                }}
            >
                {content}
            </Box>
        );
    };

    const columns: ResponsiveTableColumn<ReportRow>[] = [
        {
            key: 'order',
            header: t('reports.order'),
            noWrap: true,
            render: (report) => {
                const index = orderedReports.findIndex(
                    (item) => item.id === report.id,
                );

                return dropTarget(
                    report,
                    true,
                    <Stack
                        direction="row"
                        spacing={0.5}
                        sx={{ alignItems: 'center' }}
                    >
                        {canManageReports && (
                            <IconButton
                                size="small"
                                draggable
                                aria-label={t('reports.reorder')}
                                title={t('reports.reorder')}
                                onDragStart={(dragEvent: DragEvent) => {
                                    dragEvent.dataTransfer.effectAllowed =
                                        'move';
                                    dragEvent.dataTransfer.setData(
                                        'text/plain',
                                        report.id,
                                    );
                                    setDraggedId(report.id);
                                }}
                                onDragEnd={resetDrag}
                                onKeyDown={(keyEvent: KeyboardEvent) =>
                                    handleKeyDown(keyEvent, index)
                                }
                                sx={{
                                    cursor: 'grab',
                                    opacity: draggedId === report.id ? 0.4 : 1,
                                }}
                            >
                                <DragIndicatorIcon fontSize="small" />
                            </IconButton>
                        )}
                        {index + 1}
                    </Stack>,
                );
            },
        },
        {
            key: 'kind',
            header: t('reports.kind'),
            noWrap: true,
            render: (report) =>
                dropTarget(report, false, t(kindLabelKeys[report.kind])),
        },
        {
            key: 'title',
            header: t('reports.field_title'),
            maxWidth: 220,
            render: (report) => dropTarget(report, false, report.title),
        },
        {
            key: 'description',
            header: t('reports.description'),
            maxWidth: 320,
            render: (report) => dropTarget(report, false, report.description),
        },
        {
            key: 'author',
            header: t('reports.author'),
            noWrap: true,
            render: (report) => dropTarget(report, false, report.author),
        },
        {
            key: 'status',
            header: t('reports.status'),
            noWrap: true,
            render: (report) =>
                dropTarget(report, false, t(statusLabelKeys[report.status])),
        },
    ];

    if (canManageReports) {
        columns.push({
            key: 'admin_notes',
            header: t('reports.admin_notes'),
            maxWidth: 240,
            render: (report) =>
                dropTarget(report, false, report.admin_notes ?? ''),
        });
    }

    const actions: ResponsiveTableAction<ReportRow>[] = [
        {
            key: 'edit',
            label: t('common.edit'),
            ariaLabel: (report) =>
                t('reports.edit_of', { title: report.title }),
            icon: <EditIcon />,
            onClick: (report) => setDialog({ type: 'edit', report }),
            isHidden: (report) => !report.isOwn,
        },
    ];

    if (canManageReports) {
        actions.push({
            key: 'admin',
            label: t('reports.manage_title'),
            ariaLabel: (report) =>
                t('reports.manage_of', { title: report.title }),
            icon: <NotesIcon />,
            onClick: (report) => setDialog({ type: 'admin', report }),
        });
    }

    return (
        <>
            <Head title={t('reports.title')} />
            <PageContainer>
                <PageHeader
                    title={t('reports.title')}
                    actions={
                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={() => setDialog({ type: 'create' })}
                        >
                            {t('reports.add')}
                        </Button>
                    }
                />

                <ResponsiveTable
                    testId="reports-table"
                    rows={orderedReports}
                    getRowKey={(report) => report.id}
                    minWidth={960}
                    emptyMessage={t('reports.empty')}
                    columns={columns}
                    actions={actions}
                />
            </PageContainer>

            {(dialog?.type === 'create' || dialog?.type === 'edit') && (
                <ReportDialog
                    report={dialog.type === 'edit' ? dialog.report : null}
                    onClose={closeDialog}
                />
            )}
            {canManageReports && dialog?.type === 'admin' && (
                <AdminDialog report={dialog.report} onClose={closeDialog} />
            )}

            <FlashSnackbar />
        </>
    );
}
