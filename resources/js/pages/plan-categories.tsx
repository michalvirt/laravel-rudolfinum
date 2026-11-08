import { Form, Head } from '@inertiajs/react';
import AddIcon from '@mui/icons-material/Add';
import DeleteIcon from '@mui/icons-material/Delete';
import EditIcon from '@mui/icons-material/Edit';
import {
    Button,
    Chip,
    DialogActions,
    DialogContent,
    DialogTitle,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import { useState } from 'react';
import {
    destroy,
    store,
    update,
} from '@/actions/App/Http/Controllers/PlanEventCategoryController';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import FlashSnackbar from '@/components/flash-snackbar';
import PageContainer from '@/components/page-container';
import PageHeader from '@/components/page-header';
import ResponsiveDialog from '@/components/responsive-dialog';
import ResponsiveTable from '@/components/responsive-table';
import { useTranslation } from '@/hooks/use-translation';

type Category = {
    id: string;
    label: string;
    background_color: string;
    font_color: string;
    objectsCount: number;
};

type PlanCategoriesProps = {
    categories: Category[];
};

type DialogState =
    | { type: 'create' }
    | { type: 'edit'; category: Category }
    | { type: 'delete'; category: Category };

type DialogProps = {
    onClose: () => void;
};

function CategoryDialog({
    category,
    onClose,
}: DialogProps & { category: Category | null }) {
    const [label, setLabel] = useState(category?.label ?? '');
    const [backgroundColor, setBackgroundColor] = useState(
        category?.background_color ?? '#1565c0',
    );
    const [fontColor, setFontColor] = useState(
        category?.font_color ?? '#ffffff',
    );
    const formProps =
        category === null ? store.form() : update.form(category.id);
    const t = useTranslation().t;

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="xs">
            <Form {...formProps} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {category === null
                                ? t('categories.add_title')
                                : t('categories.edit_title')}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <TextField
                                    name="label"
                                    label={t('plan_categories.columns.label')}
                                    value={label}
                                    onChange={(event) =>
                                        setLabel(event.target.value)
                                    }
                                    autoComplete="off"
                                    autoFocus
                                    required
                                    error={Boolean(errors.label)}
                                    helperText={errors.label}
                                />
                                <Stack
                                    direction={{ xs: 'column', sm: 'row' }}
                                    spacing={2}
                                >
                                    <TextField
                                        name="background_color"
                                        type="color"
                                        label={t('categories.background_color')}
                                        value={backgroundColor}
                                        onChange={(event) =>
                                            setBackgroundColor(
                                                event.target.value,
                                            )
                                        }
                                        fullWidth
                                        required
                                        error={Boolean(errors.background_color)}
                                        helperText={errors.background_color}
                                        slotProps={{
                                            inputLabel: { shrink: true },
                                        }}
                                    />
                                    <TextField
                                        name="font_color"
                                        type="color"
                                        label={t('categories.font_color')}
                                        value={fontColor}
                                        onChange={(event) =>
                                            setFontColor(event.target.value)
                                        }
                                        fullWidth
                                        required
                                        error={Boolean(errors.font_color)}
                                        helperText={errors.font_color}
                                        slotProps={{
                                            inputLabel: { shrink: true },
                                        }}
                                    />
                                </Stack>
                                <Stack
                                    direction="row"
                                    spacing={1}
                                    sx={{ alignItems: 'center' }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{ color: 'text.secondary' }}
                                    >
                                        {t('common.preview')}
                                    </Typography>
                                    <Chip
                                        label={
                                            label ||
                                            t('plan_categories.columns.label')
                                        }
                                        size="small"
                                        sx={{
                                            bgcolor: backgroundColor,
                                            color: fontColor,
                                        }}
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
                                {category === null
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

export default function PlanCategories({ categories }: PlanCategoriesProps) {
    const [dialog, setDialog] = useState<DialogState | null>(null);

    const closeDialog = () => setDialog(null);

    const t = useTranslation().t;

    return (
        <>
            <Head title={t('nav.plan_categories')} />
            <PageContainer>
                <PageHeader
                    title={t('nav.plan_categories')}
                    actions={
                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={() => setDialog({ type: 'create' })}
                        >
                            {t('common.add-category')}
                        </Button>
                    }
                />

                <ResponsiveTable
                    testId="plan-categories-table"
                    rows={categories}
                    getRowKey={(category) => category.id}
                    minWidth={620}
                    emptyMessage={t('categories.empty')}
                    columns={[
                        {
                            key: 'preview',
                            header: t('plan_categories.columns.preview'),
                            render: (category) => (
                                <Chip
                                    label={category.label}
                                    size="small"
                                    sx={{
                                        bgcolor: category.background_color,
                                        color: category.font_color,
                                    }}
                                />
                            ),
                        },
                        {
                            key: 'label',
                            header: t('plan_categories.columns.label'),
                            render: (category) => category.label,
                        },
                        {
                            key: 'background',
                            header: t('plan_categories.columns.background'),
                            render: (category) => category.background_color,
                        },
                        {
                            key: 'font',
                            header: t('plan_categories.columns.font'),
                            render: (category) => category.font_color,
                        },
                        {
                            key: 'objects',
                            header: t('plan_categories.columns.objects'),
                            render: (category) => category.objectsCount,
                        },
                    ]}
                    actions={[
                        {
                            key: 'edit',
                            label: t('common.edit'),
                            ariaLabel: (category) =>
                                t('categories.edit_of', {
                                    label: category.label,
                                }),
                            icon: <EditIcon />,
                            onClick: (category) =>
                                setDialog({ type: 'edit', category }),
                        },
                        {
                            key: 'delete',
                            label: t('common.delete'),
                            ariaLabel: (category) =>
                                t('categories.delete_of', {
                                    label: category.label,
                                }),
                            icon: <DeleteIcon />,
                            color: 'error',
                            onClick: (category) =>
                                setDialog({ type: 'delete', category }),
                        },
                    ]}
                />
            </PageContainer>

            {dialog?.type === 'create' && (
                <CategoryDialog category={null} onClose={closeDialog} />
            )}
            {dialog?.type === 'edit' && (
                <CategoryDialog
                    category={dialog.category}
                    onClose={closeDialog}
                />
            )}
            {dialog?.type === 'delete' && (
                <ConfirmDeleteDialog
                    title={t('categories.delete_title')}
                    form={destroy.form(dialog.category.id)}
                    errorField="category"
                    onClose={closeDialog}
                >
                    {t('categories.delete_confirm', {
                        label: dialog.category.label,
                    })}
                </ConfirmDeleteDialog>
            )}

            <FlashSnackbar />
        </>
    );
}
