import { Form, Head } from '@inertiajs/react';
import AddIcon from '@mui/icons-material/Add';
import DeleteIcon from '@mui/icons-material/Delete';
import EditIcon from '@mui/icons-material/Edit';
import HowToRegIcon from '@mui/icons-material/HowToReg';
import LockResetIcon from '@mui/icons-material/LockReset';
import PersonOffIcon from '@mui/icons-material/PersonOff';
import {
    Button,
    Checkbox,
    Chip,
    DialogActions,
    DialogContent,
    DialogContentText,
    DialogTitle,
    FormControlLabel,
    FormGroup,
    FormHelperText,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import { useState } from 'react';
import {
    destroy,
    store,
    update,
} from '@/actions/App/Http/Controllers/AccountController';
import { update as updatePassword } from '@/actions/App/Http/Controllers/AccountPasswordController';
import { update as updateStatus } from '@/actions/App/Http/Controllers/AccountStatusController';
import PermissionGroupNotificationPermissionController from '@/actions/App/Http/Controllers/PermissionGroupNotificationPermissionController';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashSnackbar from '@/components/flash-snackbar';
import PageContainer from '@/components/page-container';
import PageHeader from '@/components/page-header';
import ResponsiveDialog from '@/components/responsive-dialog';
import ResponsiveTable from '@/components/responsive-table';
import { useTranslation } from '@/hooks/use-translation';

type Account = {
    id: string;
    name: string;
    surname: string;
    email: string;
    phone: string | null;
    permission_group_id: string | null;
    permission_group: string | null;
    notification_permissions: string[];
    is_enabled: boolean;
    isCurrentUser: boolean;
};

type PermissionGroup = {
    id: string;
    name: string;
    notification_permissions: string[];
};

type NotificationPermission = {
    value: string;
    label: string;
};

type AccountsProps = {
    accounts: Account[];
    permissionGroups: PermissionGroup[];
    notificationPermissions: NotificationPermission[];
};

type DialogState =
    | { type: 'create' }
    | { type: 'edit'; account: Account }
    | { type: 'password'; account: Account }
    | { type: 'status'; account: Account }
    | { type: 'group'; group: PermissionGroup }
    | { type: 'delete'; account: Account };

type DialogProps = {
    onClose: () => void;
};

function notificationLabels(
    values: string[],
    notificationPermissions: NotificationPermission[],
): string[] {
    return notificationPermissions
        .filter((permission) => values.includes(permission.value))
        .map((permission) => permission.label);
}

function NotificationChips({ labels }: { labels: string[] }) {
    if (labels.length === 0) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                —
            </Typography>
        );
    }

    return (
        <Stack
            direction="row"
            spacing={0.5}
            useFlexGap
            sx={{ flexWrap: 'wrap' }}
        >
            {labels.map((label) => (
                <Chip key={label} label={label} size="small" />
            ))}
        </Stack>
    );
}

function fullName(account: Account): string {
    return `${account.name} ${account.surname}`;
}

function AccountDialog({
    account,
    permissionGroups,
    notificationPermissions,
    onClose,
}: DialogProps & {
    account: Account | null;
    permissionGroups: PermissionGroup[];
    notificationPermissions: NotificationPermission[];
}) {
    const formProps = account === null ? store.form() : update.form(account.id);
    const [groupId, setGroupId] = useState(account?.permission_group_id ?? '');
    const group = permissionGroups.find((item) => item.id === groupId);
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="sm">
            <Form {...formProps} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {account === null
                                ? t('accounts.add')
                                : t('accounts.edit')}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <TextField
                                    name="name"
                                    label={t('common.name')}
                                    defaultValue={account?.name}
                                    autoComplete="off"
                                    autoFocus
                                    required
                                    error={Boolean(errors.name)}
                                    helperText={errors.name}
                                />
                                <TextField
                                    name="surname"
                                    label={t('profile.edit.surname')}
                                    defaultValue={account?.surname}
                                    autoComplete="off"
                                    required
                                    error={Boolean(errors.surname)}
                                    helperText={errors.surname}
                                />
                                <TextField
                                    name="email"
                                    type="email"
                                    label={t('common.email')}
                                    defaultValue={account?.email}
                                    autoComplete="off"
                                    required
                                    error={Boolean(errors.email)}
                                    helperText={errors.email}
                                />
                                <TextField
                                    name="phone"
                                    label={t('profile.edit.phone')}
                                    defaultValue={account?.phone ?? ''}
                                    autoComplete="off"
                                    error={Boolean(errors.phone)}
                                    helperText={errors.phone}
                                />
                                <TextField
                                    select
                                    name="permission_group_id"
                                    label={t('accounts.permission_group')}
                                    value={groupId}
                                    onChange={(event) =>
                                        setGroupId(event.target.value)
                                    }
                                    error={Boolean(errors.permission_group_id)}
                                    helperText={errors.permission_group_id}
                                    slotProps={{
                                        select: { native: true },
                                        inputLabel: { shrink: true },
                                    }}
                                >
                                    <option value="">
                                        {t('profile.no_group')}
                                    </option>
                                    {permissionGroups.map((group) => (
                                        <option key={group.id} value={group.id}>
                                            {group.name}
                                        </option>
                                    ))}
                                </TextField>
                                <NotificationPermissionFields
                                    notificationPermissions={
                                        notificationPermissions
                                    }
                                    selected={
                                        account?.notification_permissions ?? []
                                    }
                                    groupGrants={
                                        group?.notification_permissions ?? []
                                    }
                                    groupName={group?.name}
                                    error={errors.permissions}
                                />
                                {account === null && (
                                    <PasswordFields errors={errors} />
                                )}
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
                                {account === null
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

function NotificationPermissionFields({
    notificationPermissions,
    selected,
    groupGrants = [],
    groupName,
    error,
}: {
    notificationPermissions: NotificationPermission[];
    selected: string[];
    groupGrants?: string[];
    groupName?: string;
    error?: string;
}) {
    const { t } = useTranslation();

    return (
        <FormGroup>
            <Typography variant="subtitle2">
                {t('accounts.notifications')}
            </Typography>
            {notificationPermissions.map((permission) => (
                <FormControlLabel
                    key={permission.value}
                    control={
                        <Checkbox
                            name="permissions[]"
                            value={permission.value}
                            defaultChecked={selected.includes(permission.value)}
                        />
                    }
                    label={
                        <>
                            {permission.label}
                            {groupGrants.includes(permission.value) && (
                                <Typography
                                    variant="caption"
                                    component="span"
                                    sx={{ ml: 1, color: 'text.secondary' }}
                                >
                                    {t('accounts.also_from_group', {
                                        group: groupName ?? '',
                                    })}
                                </Typography>
                            )}
                        </>
                    }
                />
            ))}
            {error && <FormHelperText error>{error}</FormHelperText>}
        </FormGroup>
    );
}

function GroupDialog({
    group,
    notificationPermissions,
    onClose,
}: DialogProps & {
    group: PermissionGroup;
    notificationPermissions: NotificationPermission[];
}) {
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="xs">
            <Form
                {...PermissionGroupNotificationPermissionController.form(
                    group.id,
                )}
                onSuccess={onClose}
            >
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {t('accounts.notifications_of', {
                                group: group.name,
                            })}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <DialogContentText>
                                    {t('accounts.group_notifications_help')}
                                </DialogContentText>
                                <NotificationPermissionFields
                                    notificationPermissions={
                                        notificationPermissions
                                    }
                                    selected={group.notification_permissions}
                                    error={errors.permissions}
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

function PasswordFields({ errors }: { errors: Record<string, string> }) {
    const { t } = useTranslation();

    return (
        <>
            <TextField
                name="password"
                type="password"
                label={t('common.password')}
                autoComplete="new-password"
                required
                error={Boolean(errors.password)}
                helperText={errors.password}
            />
            <TextField
                name="password_confirmation"
                type="password"
                label={t('common.confirm_password')}
                autoComplete="new-password"
                required
            />
        </>
    );
}

function ResetPasswordDialog({
    account,
    onClose,
}: DialogProps & { account: Account }) {
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} fullWidth maxWidth="xs">
            <Form
                {...updatePassword.form(account.id)}
                onSuccess={onClose}
                resetOnError
            >
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>
                            {t('accounts.reset_password')}
                        </DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <DialogContentText>
                                    {t('accounts.reset_password_help', {
                                        name: fullName(account),
                                    })}
                                </DialogContentText>
                                <PasswordFields errors={errors} />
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
                                {t('accounts.reset_password')}
                            </Button>
                        </DialogActions>
                    </>
                )}
            </Form>
        </ResponsiveDialog>
    );
}

export default function Accounts({
    accounts,
    permissionGroups,
    notificationPermissions,
}: AccountsProps) {
    const { t } = useTranslation();
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const [search, setSearch] = useState('');

    const closeDialog = () => setDialog(null);
    const query = search.trim().toLowerCase();
    const visibleAccounts = accounts.filter((account) =>
        [fullName(account), account.email, account.phone ?? '']
            .join(' ')
            .toLowerCase()
            .includes(query),
    );

    return (
        <>
            <Head title={t('nav.accounts')} />
            <PageContainer>
                <PageHeader
                    title={t('nav.accounts')}
                    actions={
                        <Button
                            variant="contained"
                            startIcon={<AddIcon />}
                            onClick={() => setDialog({ type: 'create' })}
                        >
                            {t('accounts.add')}
                        </Button>
                    }
                />

                <TextField
                    type="search"
                    label={t('accounts.search')}
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    size="small"
                    fullWidth
                    sx={{ mb: 2 }}
                />

                <ResponsiveTable
                    testId="accounts-table"
                    rows={visibleAccounts}
                    getRowKey={(account) => account.id}
                    minWidth={980}
                    emptyMessage={t('accounts.empty')}
                    columns={[
                        {
                            key: 'name',
                            header: t('common.name'),
                            render: (account) => (
                                <>
                                    {fullName(account)}
                                    {account.isCurrentUser && (
                                        <Chip
                                            label={t('accounts.you')}
                                            size="small"
                                            sx={{ ml: 1 }}
                                        />
                                    )}
                                </>
                            ),
                        },
                        {
                            key: 'status',
                            header: t('accounts.status'),
                            render: (account) => (
                                <Chip
                                    label={
                                        account.is_enabled
                                            ? t('common.enabled')
                                            : t('common.disabled')
                                    }
                                    color={
                                        account.is_enabled
                                            ? 'success'
                                            : 'default'
                                    }
                                    size="small"
                                    variant={
                                        account.is_enabled
                                            ? 'filled'
                                            : 'outlined'
                                    }
                                />
                            ),
                        },
                        {
                            key: 'email',
                            header: t('common.email'),
                            render: (account) => account.email,
                        },
                        {
                            key: 'phone',
                            header: t('profile.edit.phone'),
                            render: (account) => account.phone ?? '—',
                        },
                        {
                            key: 'group',
                            header: t('accounts.permission_group'),
                            render: (account) =>
                                account.permission_group ?? (
                                    <Typography
                                        variant="body2"
                                        sx={{ color: 'text.secondary' }}
                                    >
                                        {t('profile.no_group')}
                                    </Typography>
                                ),
                        },
                        {
                            key: 'notifications',
                            header: t('accounts.notifications'),
                            render: (account) => (
                                <NotificationChips
                                    labels={notificationLabels(
                                        account.notification_permissions,
                                        notificationPermissions,
                                    )}
                                />
                            ),
                        },
                    ]}
                    actions={[
                        {
                            key: 'edit',
                            label: t('common.edit'),
                            ariaLabel: (account) =>
                                t('accounts.edit_of', {
                                    name: fullName(account),
                                }),
                            icon: <EditIcon />,
                            onClick: (account) =>
                                setDialog({ type: 'edit', account }),
                        },
                        {
                            key: 'password',
                            label: t('accounts.reset_password'),
                            ariaLabel: (account) =>
                                t('accounts.reset_password_of', {
                                    name: fullName(account),
                                }),
                            icon: <LockResetIcon />,
                            onClick: (account) =>
                                setDialog({ type: 'password', account }),
                        },
                        {
                            key: 'disable',
                            label: t('accounts.disable'),
                            ariaLabel: (account) =>
                                t('accounts.disable_of', {
                                    name: fullName(account),
                                }),
                            icon: <PersonOffIcon />,
                            isHidden: (account) => !account.is_enabled,
                            disabledReason: (account) =>
                                account.isCurrentUser
                                    ? t('accounts.cannot_disable_self')
                                    : null,
                            onClick: (account) =>
                                setDialog({ type: 'status', account }),
                        },
                        {
                            key: 'enable',
                            label: t('accounts.enable'),
                            ariaLabel: (account) =>
                                t('accounts.enable_of', {
                                    name: fullName(account),
                                }),
                            icon: <HowToRegIcon />,
                            isHidden: (account) => account.is_enabled,
                            onClick: (account) =>
                                setDialog({ type: 'status', account }),
                        },
                        {
                            key: 'delete',
                            label: t('common.delete'),
                            ariaLabel: (account) =>
                                t('accounts.delete_of', {
                                    name: fullName(account),
                                }),
                            icon: <DeleteIcon />,
                            color: 'error',
                            disabledReason: (account) => {
                                if (account.isCurrentUser) {
                                    return t('accounts.cannot_delete_self');
                                }

                                if (account.is_enabled) {
                                    return t('accounts.cannot_delete_enabled');
                                }

                                return null;
                            },
                            onClick: (account) =>
                                setDialog({ type: 'delete', account }),
                        },
                    ]}
                />

                <Typography variant="h6" component="h2" sx={{ mt: 4, mb: 1 }}>
                    {t('accounts.notifications_by_group')}
                </Typography>
                <ResponsiveTable
                    testId="permission-groups-table"
                    rows={permissionGroups}
                    getRowKey={(group) => group.id}
                    minWidth={480}
                    emptyMessage={t('accounts.no_groups')}
                    columns={[
                        {
                            key: 'group',
                            header: t('accounts.permission_group'),
                            render: (group) => group.name,
                        },
                        {
                            key: 'notifications',
                            header: t('accounts.notifications'),
                            render: (group) => (
                                <NotificationChips
                                    labels={notificationLabels(
                                        group.notification_permissions,
                                        notificationPermissions,
                                    )}
                                />
                            ),
                        },
                    ]}
                    actions={[
                        {
                            key: 'edit',
                            label: t('accounts.edit_notifications'),
                            ariaLabel: (group) =>
                                t('accounts.edit_notifications_of', {
                                    name: group.name,
                                }),
                            icon: <EditIcon />,
                            onClick: (group) =>
                                setDialog({ type: 'group', group }),
                        },
                    ]}
                />
            </PageContainer>

            {dialog?.type === 'create' && (
                <AccountDialog
                    account={null}
                    permissionGroups={permissionGroups}
                    notificationPermissions={notificationPermissions}
                    onClose={closeDialog}
                />
            )}
            {dialog?.type === 'edit' && (
                <AccountDialog
                    account={dialog.account}
                    permissionGroups={permissionGroups}
                    notificationPermissions={notificationPermissions}
                    onClose={closeDialog}
                />
            )}
            {dialog?.type === 'group' && (
                <GroupDialog
                    group={dialog.group}
                    notificationPermissions={notificationPermissions}
                    onClose={closeDialog}
                />
            )}
            {dialog?.type === 'password' && (
                <ResetPasswordDialog
                    account={dialog.account}
                    onClose={closeDialog}
                />
            )}
            {dialog?.type === 'status' && (
                <ConfirmDialog
                    title={
                        dialog.account.is_enabled
                            ? t('accounts.disable_title')
                            : t('accounts.enable_title')
                    }
                    confirmLabel={
                        dialog.account.is_enabled
                            ? t('accounts.disable')
                            : t('accounts.enable')
                    }
                    confirmColor={
                        dialog.account.is_enabled ? 'warning' : 'primary'
                    }
                    form={updateStatus.form(dialog.account.id)}
                    errorField="is_enabled"
                    onClose={closeDialog}
                >
                    <input
                        type="hidden"
                        name="is_enabled"
                        value={dialog.account.is_enabled ? '0' : '1'}
                    />
                    {dialog.account.is_enabled
                        ? t('accounts.disable_confirm', {
                              name: fullName(dialog.account),
                          })
                        : t('accounts.enable_confirm', {
                              name: fullName(dialog.account),
                          })}
                </ConfirmDialog>
            )}
            {dialog?.type === 'delete' && (
                <ConfirmDeleteDialog
                    title={t('accounts.delete_title')}
                    form={destroy.form(dialog.account.id)}
                    onClose={closeDialog}
                >
                    {t('accounts.delete_confirm', {
                        name: fullName(dialog.account),
                        email: dialog.account.email,
                    })}
                </ConfirmDeleteDialog>
            )}

            <FlashSnackbar />
        </>
    );
}
