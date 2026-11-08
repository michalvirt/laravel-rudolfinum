import { Form, Head } from '@inertiajs/react';
import {
    Alert,
    Box,
    Button,
    Checkbox,
    FormControlLabel,
    Paper,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import { phoneLandscapeQuery } from '@/hooks/use-drawer-layout';
import { useTranslation } from '@/hooks/use-translation';
import { store } from '@/actions/App/Http/Controllers/AuthenticatedSessionController';

export default function Login() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('common.log_in')} />
            <Box
                sx={{
                    maxWidth: 420,
                    mx: 'auto',
                    p: 2,
                    pt: { xs: 2, sm: 8 },
                    [`@media ${phoneLandscapeQuery}`]: { pt: 2 },
                }}
            >
                <Paper sx={{ p: { xs: 2, sm: 3 } }}>
                    <Typography variant="h5" component="h1" sx={{ mb: 2 }}>
                        {t('common.log_in')}
                    </Typography>
                    <Form {...store.form()} resetOnError={['password']}>
                        {({ errors, processing }) => (
                            <Stack spacing={2}>
                                {errors.email && (
                                    <Alert severity="error">
                                        {errors.email}
                                    </Alert>
                                )}
                                <TextField
                                    name="email"
                                    type="email"
                                    label={t('common.email')}
                                    autoComplete="username"
                                    autoFocus
                                    required
                                    error={Boolean(errors.email)}
                                />
                                <TextField
                                    name="password"
                                    type="password"
                                    label={t('common.password')}
                                    autoComplete="current-password"
                                    required
                                    error={Boolean(errors.password)}
                                    helperText={errors.password}
                                />
                                <FormControlLabel
                                    control={
                                        <Checkbox name="remember" value="1" />
                                    }
                                    label={t('login.remember_me')}
                                />
                                <Button
                                    type="submit"
                                    variant="contained"
                                    disabled={processing}
                                >
                                    {t('common.log_in')}
                                </Button>
                            </Stack>
                        )}
                    </Form>
                </Paper>
            </Box>
        </>
    );
}
