import { Form, Head, router, useHttp, usePage } from '@inertiajs/react';
import AddIcon from '@mui/icons-material/Add';
import CheckIcon from '@mui/icons-material/Check';
import DeleteIcon from '@mui/icons-material/Delete';
import DoneAllIcon from '@mui/icons-material/DoneAll';
import EditIcon from '@mui/icons-material/Edit';
import PlayArrowIcon from '@mui/icons-material/PlayArrow';
import VisibilityIcon from '@mui/icons-material/Visibility';
import WarningAmberIcon from '@mui/icons-material/WarningAmber';
import {
    Alert,
    Box,
    Button,
    Chip,
    DialogActions,
    DialogContent,
    DialogTitle,
    FormControlLabel,
    Stack,
    Switch,
    TextField,
    Typography,
} from '@mui/material';
import { useState } from 'react';
import {
    accept,
    acceptAll,
} from '@/actions/App/Http/Controllers/PlanImportChangeController';
import {
    destroy,
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/PlanImportController';
import PlanImportRunController from '@/actions/App/Http/Controllers/PlanImportRunController';
import PlanImportTabsController from '@/actions/App/Http/Controllers/PlanImportTabsController';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import FlashSnackbar from '@/components/flash-snackbar';
import LocalDateTime from '@/components/local-date-time';
import PageContainer from '@/components/page-container';
import PageHeader from '@/components/page-header';
import ResponsiveDialog from '@/components/responsive-dialog';
import ResponsiveTable from '@/components/responsive-table';
import { type TranslationKey, useTranslation } from '@/hooks/use-translation';

type ImportField =
    | 'weekday'
    | 'service'
    | 'name'
    | 'comment'
    | 'operator_1'
    | 'operator_2'
    | 'htl_1'
    | 'htl_2';

type SheetRow = {
    id: string;
    row_number: number;
    date: string;
    changed_fields: Partial<Record<ImportField, string | null>>;
    hasChanges: boolean;
} & Record<ImportField, string | null>;

type SheetImport = {
    id: string;
    hasApiKey: boolean;
    spreadsheet_id: string;
    sheet_names: string[];
    sheet_name: string;
    first_row: number;
    last_row: number;
    year: number;
    auto_import: boolean;
    cron_expression: string;
    last_imported_at: string | null;
    last_import_status: 'success' | 'failed' | null;
    last_import_message: string | null;
    changedCount: number;
};

type Defaults = {
    hasApiKey: boolean;
    spreadsheet_id: string;
    first_row: number;
    last_row: number;
    year: number;
    cron_expression: string;
};

type PlanImportProps = {
    imports: SheetImport[];
    selectedId: string | null;
    rows: SheetRow[];
    defaults: Defaults;
};

type DialogState =
    | { type: 'create' }
    | { type: 'edit'; sheetImport: SheetImport }
    | { type: 'delete'; sheetImport: SheetImport };

/**
 * The columns of the imported rows. A column has either a `labelKey` of the
 * dictionary or a plain `label` that is the same in every language (the names
 * of the staff fields of the sheet). The labels are translated inside the
 * component, because the translation function is a hook.
 */
const columns: {
    field: ImportField;
    labelKey?: TranslationKey;
    label?: string;
    maxWidth?: number;
}[] = [
    { field: 'service', labelKey: 'common.import-service' },
    { field: 'name', labelKey: 'common.import-event', maxWidth: 350 },
    { field: 'comment', labelKey: 'common.import-comment', maxWidth: 200 },
    { field: 'operator_1', label: 'Operator 1', maxWidth: 120 },
    { field: 'operator_2', label: 'Operator 2', maxWidth: 120 },
    { field: 'htl_1', label: 'HTL 1', maxWidth: 120 },
    { field: 'htl_2', label: 'HTL 2', maxWidth: 120 },
];

function ChangedValue({
    current,
    incoming,
}: {
    current: string | null;
    incoming: string | null;
}) {
    return (
        <Stack spacing={0.5}>
            <Typography
                variant="body2"
                sx={{ color: 'text.secondary', textDecoration: 'line-through' }}
            >
                {current ?? '—'}
            </Typography>
            <Typography variant="body2" sx={{ fontWeight: 700 }}>
                {incoming ?? '—'}
            </Typography>
        </Stack>
    );
}

function ImportDialog({
    sheetImport,
    defaults,
    onClose,
}: {
    sheetImport: SheetImport | null;
    defaults: Defaults;
    onClose: () => void;
}) {
    const t = useTranslation().t;
    const http = useHttp<
        { api_key: string; spreadsheet_id: string; import_id: string },
        { sheet_names: string[] }
    >({
        api_key: '',
        spreadsheet_id: sheetImport?.spreadsheet_id ?? defaults.spreadsheet_id,
        import_id: sheetImport?.id ?? '',
    });
    const [tabs, setTabs] = useState<string[]>(sheetImport?.sheet_names ?? []);
    const [sheetName, setSheetName] = useState(sheetImport?.sheet_name ?? '');
    const [year, setYear] = useState(
        String(sheetImport?.year ?? defaults.year),
    );

    const hasSavedKey = sheetImport?.hasApiKey ?? defaults.hasApiKey;
    const tabsError = (http.errors as Record<string, string | undefined>).sheet;

    const loadTabs = () => {
        http.clearErrors();
        http.post(PlanImportTabsController().url, {
            onSuccess: (response) => {
                setTabs(response.sheet_names);

                if (!response.sheet_names.includes(sheetName)) {
                    setSheetName('');
                }
            },
        }).catch(() => undefined);
    };

    const selectSheet = (name: string) => {
        setSheetName(name);

        const yearInName = name.match(/\d{4}/)?.[0];

        if (yearInName) {
            setYear(yearInName);
        }
    };

    const formProps =
        sheetImport === null ? store.form() : update.form(sheetImport.id);

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="md">
            <Form {...formProps} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {sheetImport === null
                                ? t('import.add')
                                : t('import.edit_of', {
                                      name: sheetImport.sheet_name,
                                  })}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                {(errors.sheet || tabsError) && (
                                    <Alert severity="error">
                                        {errors.sheet ?? tabsError}
                                    </Alert>
                                )}
                                <Stack
                                    direction={{ xs: 'column', md: 'row' }}
                                    spacing={2}
                                    sx={{ alignItems: { md: 'flex-start' } }}
                                >
                                    <TextField
                                        name="api_key"
                                        type="password"
                                        label={t('import.api_key')}
                                        value={http.data.api_key}
                                        onChange={(event) =>
                                            http.setData(
                                                'api_key',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="off"
                                        size="small"
                                        fullWidth
                                        required={!hasSavedKey}
                                        error={Boolean(
                                            errors.api_key ??
                                            http.errors.api_key,
                                        )}
                                        helperText={
                                            errors.api_key ??
                                            http.errors.api_key ??
                                            (hasSavedKey
                                                ? t('import.api_key_help')
                                                : undefined)
                                        }
                                    />
                                    <TextField
                                        name="spreadsheet_id"
                                        label={t('import.sheet_id')}
                                        value={http.data.spreadsheet_id}
                                        onChange={(event) =>
                                            http.setData(
                                                'spreadsheet_id',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="off"
                                        size="small"
                                        fullWidth
                                        required
                                        error={Boolean(
                                            errors.spreadsheet_id ??
                                            http.errors.spreadsheet_id,
                                        )}
                                        helperText={
                                            errors.spreadsheet_id ??
                                            http.errors.spreadsheet_id ??
                                            t('import.sheet_id_help')
                                        }
                                    />
                                    <Button
                                        variant="outlined"
                                        onClick={loadTabs}
                                        disabled={http.processing}
                                        sx={{
                                            flexShrink: 0,
                                            whiteSpace: 'nowrap',
                                        }}
                                    >
                                        {t('import.load_tabs')}
                                    </Button>
                                </Stack>
                                <Stack
                                    direction={{ xs: 'column', md: 'row' }}
                                    spacing={2}
                                    sx={{ alignItems: { md: 'flex-start' } }}
                                >
                                    <TextField
                                        select
                                        name="sheet_name"
                                        label={t('import.month_tab')}
                                        value={sheetName}
                                        onChange={(event) =>
                                            selectSheet(event.target.value)
                                        }
                                        size="small"
                                        fullWidth
                                        required
                                        error={Boolean(errors.sheet_name)}
                                        helperText={
                                            errors.sheet_name ??
                                            (tabs.length === 0
                                                ? t('import.load_tabs_first')
                                                : undefined)
                                        }
                                        slotProps={{
                                            select: { native: true },
                                            inputLabel: { shrink: true },
                                        }}
                                    >
                                        <option value="" disabled>
                                            {t('import.select_tab')}
                                        </option>
                                        {tabs.map((name) => (
                                            <option key={name} value={name}>
                                                {name}
                                            </option>
                                        ))}
                                    </TextField>
                                    <TextField
                                        name="first_row"
                                        type="number"
                                        label={t('import.rows_from')}
                                        defaultValue={
                                            sheetImport?.first_row ??
                                            defaults.first_row
                                        }
                                        size="small"
                                        required
                                        error={Boolean(errors.first_row)}
                                        helperText={errors.first_row}
                                        sx={{ minWidth: { md: 120 } }}
                                    />
                                    <TextField
                                        name="last_row"
                                        type="number"
                                        label={t('import.rows_to')}
                                        defaultValue={
                                            sheetImport?.last_row ??
                                            defaults.last_row
                                        }
                                        size="small"
                                        required
                                        error={Boolean(errors.last_row)}
                                        helperText={errors.last_row}
                                        sx={{ minWidth: { md: 120 } }}
                                    />
                                    <TextField
                                        name="year"
                                        type="number"
                                        label={t('import.year')}
                                        value={year}
                                        onChange={(event) =>
                                            setYear(event.target.value)
                                        }
                                        size="small"
                                        required
                                        error={Boolean(errors.year)}
                                        helperText={
                                            errors.year ?? t('import.year_help')
                                        }
                                        sx={{ minWidth: { md: 120 } }}
                                    />
                                </Stack>
                                <Stack
                                    direction={{ xs: 'column', md: 'row' }}
                                    spacing={2}
                                    sx={{ alignItems: { md: 'flex-start' } }}
                                >
                                    <FormControlLabel
                                        control={
                                            <Switch
                                                name="auto_import"
                                                value="1"
                                                defaultChecked={
                                                    sheetImport?.auto_import ??
                                                    false
                                                }
                                            />
                                        }
                                        label={t('import.automatic')}
                                        sx={{ flexShrink: 0, minHeight: 40 }}
                                    />
                                    <TextField
                                        name="cron_expression"
                                        label={t('import.cron')}
                                        defaultValue={
                                            sheetImport?.cron_expression ??
                                            defaults.cron_expression
                                        }
                                        size="small"
                                        required
                                        autoComplete="off"
                                        error={Boolean(errors.cron_expression)}
                                        helperText={
                                            errors.cron_expression ??
                                            t('import.cron_help')
                                        }
                                        sx={{ minWidth: { md: 280 } }}
                                    />
                                </Stack>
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
                                {sheetImport === null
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

export default function PlanImport({
    imports,
    selectedId,
    rows,
    defaults,
}: PlanImportProps) {
    const { errors } = usePage().props;
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [running, setRunning] = useState<string | null>(null);
    const selected = imports.find((item) => item.id === selectedId) ?? null;
    const changedCount = rows.filter((row) => row.hasChanges).length;

    const t = useTranslation().t;

    const run = (id: string) =>
        router.post(
            PlanImportRunController(id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setRunning(id),
                onFinish: () => setRunning(null),
            },
        );

    return (
        <>
            <Head title={t('nav.import_plan')} />
            <PageContainer>
                <PageHeader
                    title={t('nav.import_plan_full')}
                    actions={
                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={() => setDialog({ type: 'create' })}
                        >
                            {t('import.add')}
                        </Button>
                    }
                />

                {errors.sheet && (
                    <Alert severity="error" sx={{ mb: 2 }}>
                        {errors.sheet}
                    </Alert>
                )}

                <ResponsiveTable
                    testId="plan-imports-table"
                    rows={imports}
                    getRowKey={(item) => item.id}
                    minWidth={900}
                    isRowSelected={(item) => item.id === selectedId}
                    emptyMessage={t('import.empty')}
                    columns={[
                        {
                            key: 'tab',
                            header: t('import.tab'),
                            render: (item) => (
                                <>
                                    {item.sheet_name}
                                    {item.changedCount > 0 && (
                                        <Chip
                                            icon={<WarningAmberIcon />}
                                            label={t('import.changed_count', {
                                                count: item.changedCount,
                                            })}
                                            color="warning"
                                            size="small"
                                            sx={{ ml: 1 }}
                                        />
                                    )}
                                </>
                            ),
                        },
                        {
                            key: 'sheet-id',
                            header: t('import.sheet_id'),
                            render: (item) => (
                                <Box
                                    sx={{
                                        maxWidth: { sm: 160 },
                                        overflow: 'hidden',
                                        textOverflow: 'ellipsis',
                                    }}
                                >
                                    {item.spreadsheet_id}
                                </Box>
                            ),
                        },
                        {
                            key: 'rows',
                            header: t('import.rows'),
                            noWrap: true,
                            render: (item) =>
                                `${item.first_row}–${item.last_row}`,
                        },
                        {
                            key: 'year',
                            header: t('import.year'),
                            render: (item) => item.year,
                        },
                        {
                            key: 'schedule',
                            header: t('import.schedule'),
                            noWrap: true,
                            render: (item) =>
                                item.auto_import ? (
                                    <Chip
                                        label={item.cron_expression}
                                        size="small"
                                        color="primary"
                                        variant="outlined"
                                    />
                                ) : (
                                    t('import.manual')
                                ),
                        },
                        {
                            key: 'last-import',
                            header: t('import.last'),
                            render: (item) =>
                                item.last_imported_at === null ? (
                                    <Typography
                                        variant="body2"
                                        sx={{ color: 'text.secondary' }}
                                    >
                                        {t('import.never')}
                                    </Typography>
                                ) : (
                                    <Stack spacing={0.5}>
                                        <Typography variant="body2">
                                            <LocalDateTime
                                                value={item.last_imported_at}
                                            />
                                        </Typography>
                                        <Chip
                                            label={
                                                item.last_import_message ??
                                                (item.last_import_status ===
                                                'failed'
                                                    ? t('import.status.failed')
                                                    : t(
                                                          'import.status.success',
                                                      ))
                                            }
                                            color={
                                                item.last_import_status ===
                                                'failed'
                                                    ? 'error'
                                                    : 'success'
                                            }
                                            size="small"
                                            variant="outlined"
                                            sx={{
                                                alignSelf: 'flex-start',
                                                height: 'auto',
                                                '& .MuiChip-label': {
                                                    whiteSpace: 'normal',
                                                },
                                            }}
                                        />
                                    </Stack>
                                ),
                        },
                    ]}
                    actions={[
                        {
                            key: 'rows',
                            label: t('import.show_rows'),
                            ariaLabel: (item) =>
                                t('import.show_rows_of', {
                                    name: item.sheet_name,
                                }),
                            icon: <VisibilityIcon />,
                            onClick: (item) =>
                                router.get(
                                    index({ query: { import: item.id } }).url,
                                    {},
                                    { preserveScroll: true },
                                ),
                        },
                        {
                            key: 'run',
                            label: t('import.run_again'),
                            ariaLabel: (item) =>
                                t('import.run_of', {
                                    name: item.sheet_name,
                                }),
                            icon: <PlayArrowIcon />,
                            disabledReason: () =>
                                running !== null ? t('import.running') : null,
                            onClick: (item) => run(item.id),
                        },
                        {
                            key: 'edit',
                            label: t('common.edit'),
                            ariaLabel: (item) =>
                                t('import.edit_of', {
                                    name: item.sheet_name,
                                }),
                            icon: <EditIcon />,
                            onClick: (item) =>
                                setDialog({ type: 'edit', sheetImport: item }),
                        },
                        {
                            key: 'delete',
                            label: t('common.delete'),
                            ariaLabel: (item) =>
                                t('import.delete_of', {
                                    name: item.sheet_name,
                                }),
                            icon: <DeleteIcon />,
                            color: 'error',
                            onClick: (item) =>
                                setDialog({
                                    type: 'delete',
                                    sheetImport: item,
                                }),
                        },
                    ]}
                />

                {selected !== null && (
                    <>
                        <Stack
                            direction="row"
                            spacing={1}
                            useFlexGap
                            sx={{
                                mt: 3,
                                mb: 1,
                                flexWrap: 'wrap',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                            }}
                        >
                            <Typography variant="h6" component="h2">
                                {t('import.rows_of', {
                                    name: selected.sheet_name,
                                })}
                                {changedCount > 0 && (
                                    <Chip
                                        icon={<WarningAmberIcon />}
                                        label={t('import.changed_in_sheet', {
                                            count: changedCount,
                                        })}
                                        color="warning"
                                        size="small"
                                        sx={{ ml: 1 }}
                                    />
                                )}
                            </Typography>
                            {changedCount > 0 && (
                                <Button
                                    startIcon={<DoneAllIcon />}
                                    onClick={() =>
                                        router.post(
                                            acceptAll(selected.id).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {t('import.accept_all')}
                                </Button>
                            )}
                        </Stack>

                        <ResponsiveTable
                            testId="plan-import-rows-table"
                            rows={rows}
                            getRowKey={(row) => row.id}
                            minWidth={1100}
                            isRowHighlighted={(row) => row.hasChanges}
                            emptyMessage={t('import.nothing_yet')}
                            columns={[
                                {
                                    key: 'row',
                                    header: t('common.import-row'),
                                    render: (row) => row.row_number,
                                },
                                {
                                    key: 'date',
                                    header: t('common.import-date'),
                                    noWrap: true,
                                    render: (row) =>
                                        `${row.date}${row.weekday ? ` (${row.weekday})` : ''}`,
                                },
                                ...columns.map((column) => ({
                                    key: column.field,
                                    header: column.labelKey
                                        ? t(column.labelKey)
                                        : column.label,
                                    maxWidth: column.maxWidth,
                                    render: (row: SheetRow) =>
                                        column.field in row.changed_fields ? (
                                            <ChangedValue
                                                current={row[column.field]}
                                                incoming={
                                                    row.changed_fields[
                                                        column.field
                                                    ] ?? null
                                                }
                                            />
                                        ) : (
                                            (row[column.field] ?? '—')
                                        ),
                                })),
                                {
                                    key: 'check',
                                    header: t('import.check'),
                                    render: (row) =>
                                        row.hasChanges ? (
                                            <Chip
                                                icon={<WarningAmberIcon />}
                                                label={t('import.changed')}
                                                color="warning"
                                                size="small"
                                            />
                                        ) : (
                                            <Chip
                                                label={t('import.same')}
                                                color="success"
                                                size="small"
                                                variant="outlined"
                                            />
                                        ),
                                },
                            ]}
                            actions={[
                                {
                                    key: 'accept',
                                    label: t('import.accept_sheet'),
                                    ariaLabel: (row) =>
                                        t('import.accept_of', {
                                            date: row.date,
                                        }),
                                    icon: <CheckIcon />,
                                    isHidden: (row) => !row.hasChanges,
                                    onClick: (row) =>
                                        router.post(
                                            accept(row.id).url,
                                            {},
                                            { preserveScroll: true },
                                        ),
                                },
                            ]}
                        />
                    </>
                )}
            </PageContainer>

            {dialog?.type === 'create' && (
                <ImportDialog
                    sheetImport={null}
                    defaults={defaults}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog?.type === 'edit' && (
                <ImportDialog
                    sheetImport={dialog.sheetImport}
                    defaults={defaults}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog?.type === 'delete' && (
                <ConfirmDeleteDialog
                    title={t('import.delete_title')}
                    form={destroy.form(dialog.sheetImport.id)}
                    onClose={() => setDialog(null)}
                >
                    {t('import.delete_confirm', {
                        name: dialog.sheetImport.sheet_name,
                    })}
                </ConfirmDeleteDialog>
            )}

            <FlashSnackbar autoHideDuration={6000} />
        </>
    );
}
