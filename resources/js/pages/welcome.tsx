import { Form, Head, usePage } from '@inertiajs/react';
import EditIcon from '@mui/icons-material/Edit';
import EmailIcon from '@mui/icons-material/Email';
import LockIcon from '@mui/icons-material/Lock';
import PhoneIcon from '@mui/icons-material/Phone';
import LanguageIcon from '@mui/icons-material/Language';
import PaletteIcon from '@mui/icons-material/Palette';
import {
    Avatar,
    Box,
    Button,
    Card,
    CardActions,
    CardContent,
    Chip,
    DialogActions,
    DialogContent,
    DialogContentText,
    DialogTitle,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { update as updateProfile } from '@/actions/App/Http/Controllers/ProfileController';
import { update as updatePassword } from '@/actions/App/Http/Controllers/ProfilePasswordController';
import FlashSnackbar from '@/components/flash-snackbar';
import LanguageSelect from '@/components/language-select';
import PageContainer from '@/components/page-container';
import ResponsiveDialog from '@/components/responsive-dialog';
import { calendarGridQuery } from '@/hooks/use-calendar-grid';
import { useTranslation } from '@/hooks/use-translation';
import type { ColorScheme, Locale, User } from '@/types';

type DialogName = 'profile' | 'password';

const colorSchemes: ColorScheme[] = ['light', 'dark', 'system'];

function initials(user: User): string {
    return `${user.name.charAt(0)}${user.surname.charAt(0)}`.toUpperCase();
}

function DetailRow({
    icon,
    children,
}: {
    icon: ReactNode;
    children: ReactNode;
}) {
    return (
        <Stack
            direction="row"
            spacing={1.5}
            sx={{ alignItems: 'center', minWidth: 0 }}
        >
            <Box sx={{ color: 'text.secondary', display: 'flex' }}>{icon}</Box>
            <Typography
                variant="body1"
                sx={{ minWidth: 0, overflowWrap: 'anywhere' }}
            >
                {children}
            </Typography>
        </Stack>
    );
}

function EditProfileDialog({
    user,
    colorScheme,
    locale,
    onClose,
}: {
    user: User;
    colorScheme: ColorScheme;
    locale: Locale;
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} maxWidth="xs">
            <Form {...updateProfile.form()} onSuccess={onClose}>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>{t('profile.edit.title')}</DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <TextField
                                    name="name"
                                    label={t('profile.edit.name')}
                                    defaultValue={user.name}
                                    autoComplete="given-name"
                                    autoFocus
                                    required
                                    error={Boolean(errors.name)}
                                    helperText={errors.name}
                                />
                                <TextField
                                    name="surname"
                                    label={t('profile.edit.surname')}
                                    defaultValue={user.surname}
                                    autoComplete="family-name"
                                    required
                                    error={Boolean(errors.surname)}
                                    helperText={errors.surname}
                                />
                                <TextField
                                    name="phone"
                                    label={t('profile.edit.phone')}
                                    defaultValue={user.phone ?? ''}
                                    autoComplete="tel"
                                    error={Boolean(errors.phone)}
                                    helperText={errors.phone}
                                />
                                <TextField
                                    name="email"
                                    type="email"
                                    label={t('profile.edit.email')}
                                    defaultValue={user.email}
                                    autoComplete="email"
                                    required
                                    error={Boolean(errors.email)}
                                    helperText={errors.email}
                                />
                                <TextField
                                    select
                                    name="color_scheme"
                                    label={t('profile.edit.theme')}
                                    defaultValue={colorScheme}
                                    error={Boolean(errors.color_scheme)}
                                    helperText={
                                        errors.color_scheme ??
                                        t('profile.edit.theme_help')
                                    }
                                    slotProps={{
                                        select: { native: true },
                                        inputLabel: { shrink: true },
                                    }}
                                >
                                    {colorSchemes.map((value) => (
                                        <option key={value} value={value}>
                                            {t(`color_scheme.${value}`)}
                                        </option>
                                    ))}
                                </TextField>
                                <LanguageSelect
                                    defaultValue={locale}
                                    error={errors.locale}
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

function ChangePasswordDialog({ onClose }: { onClose: () => void }) {
    const { t } = useTranslation();

    return (
        <ResponsiveDialog open onClose={onClose} maxWidth="xs">
            <Form {...updatePassword.form()} onSuccess={onClose} resetOnError>
                {({ errors, processing }) => (
                    <>
                        <DialogTitle>{t('profile.password.title')}</DialogTitle>
                        <DialogContent>
                            <Stack spacing={2} sx={{ pt: 1 }}>
                                <DialogContentText>
                                    {t('profile.password.hint')}
                                </DialogContentText>
                                <TextField
                                    name="current_password"
                                    type="password"
                                    label={t('profile.password.current')}
                                    autoComplete="current-password"
                                    autoFocus
                                    required
                                    error={Boolean(errors.current_password)}
                                    helperText={errors.current_password}
                                />
                                <TextField
                                    name="password"
                                    type="password"
                                    label={t('profile.password.new')}
                                    autoComplete="new-password"
                                    required
                                    error={Boolean(errors.password)}
                                    helperText={errors.password}
                                />
                                <TextField
                                    name="password_confirmation"
                                    type="password"
                                    label={t('profile.password.confirm')}
                                    autoComplete="new-password"
                                    required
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
                                {t('profile.password.button')}
                            </Button>
                        </DialogActions>
                    </>
                )}
            </Form>
        </ResponsiveDialog>
    );
}

export default function Welcome() {
    const {
        auth,
        color_scheme: colorScheme,
        locale,
        locales,
    } = usePage().props;
    const { t } = useTranslation();
    const { user } = auth;
    const [dialog, setDialog] = useState<DialogName | null>(null);
    const closeDialog = () => setDialog(null);

    // The server redirects guests to the login page, so this is only a type guard.
    if (user === null) {
        return null;
    }

    return (
        <>
            <Head title={t('profile.page_title')} />
            <PageContainer>
                <Box
                    sx={{
                        mt: 2,
                        display: 'grid',
                        gap: 2,
                        gridTemplateColumns: '1fr',
                        alignItems: 'start',
                        [`@media ${calendarGridQuery}`]: {
                            gridTemplateColumns: '1fr 1fr',
                        },
                    }}
                >
                    <Card variant="outlined" data-testid="profile-card">
                        <CardContent>
                            <Stack
                                direction="row"
                                spacing={2}
                                sx={{ alignItems: 'center', mb: 2 }}
                            >
                                <Avatar
                                    aria-hidden
                                    sx={{
                                        width: 64,
                                        height: 64,
                                        bgcolor: 'primary.main',
                                        color: 'primary.contrastText',
                                        fontSize: '1.5rem',
                                    }}
                                >
                                    {initials(user)}
                                </Avatar>
                                <Box sx={{ minWidth: 0 }}>
                                    <Typography
                                        variant="h5"
                                        component="h1"
                                        sx={{ overflowWrap: 'anywhere' }}
                                    >
                                        {user.name} {user.surname}
                                    </Typography>
                                    <Chip
                                        size="small"
                                        label={
                                            user.permission_group ??
                                            t('profile.no_group')
                                        }
                                        sx={{ mt: 0.5 }}
                                    />
                                </Box>
                            </Stack>
                            <Stack spacing={1.5}>
                                <DetailRow icon={<EmailIcon />}>
                                    {user.email}
                                </DetailRow>
                                <DetailRow icon={<PhoneIcon />}>
                                    {user.phone ?? '—'}
                                </DetailRow>
                                <DetailRow icon={<PaletteIcon />}>
                                    {t('profile.details.theme', {
                                        theme: t(`color_scheme.${colorScheme}`),
                                    })}
                                </DetailRow>
                                <DetailRow icon={<LanguageIcon />}>
                                    {t('profile.details.language', {
                                        language:
                                            locales.find(
                                                (option) =>
                                                    option.value ===
                                                    user.locale,
                                            )?.label ?? user.locale,
                                    })}
                                </DetailRow>
                            </Stack>
                        </CardContent>
                        <CardActions sx={{ px: 2, pb: 2 }}>
                            <Button
                                variant="contained"
                                startIcon={<EditIcon />}
                                onClick={() => setDialog('profile')}
                            >
                                {t('profile.edit.button')}
                            </Button>
                        </CardActions>
                    </Card>

                    <Card variant="outlined" data-testid="security-card">
                        <CardContent>
                            <Typography
                                variant="h6"
                                component="h2"
                                gutterBottom
                            >
                                {t('profile.security.title')}
                            </Typography>
                            <Typography
                                variant="body2"
                                sx={{ color: 'text.secondary' }}
                            >
                                {t('profile.security.description')}
                            </Typography>
                        </CardContent>
                        <CardActions sx={{ px: 2, pb: 2 }}>
                            <Button
                                variant="outlined"
                                startIcon={<LockIcon />}
                                onClick={() => setDialog('password')}
                            >
                                {t('profile.password.button')}
                            </Button>
                        </CardActions>
                    </Card>
                </Box>
            </PageContainer>

            {dialog === 'profile' && (
                <EditProfileDialog
                    user={user}
                    colorScheme={colorScheme}
                    locale={locale}
                    onClose={closeDialog}
                />
            )}
            {dialog === 'password' && (
                <ChangePasswordDialog onClose={closeDialog} />
            )}

            <FlashSnackbar />
        </>
    );
}
