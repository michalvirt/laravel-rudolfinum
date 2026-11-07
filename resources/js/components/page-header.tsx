import { Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';

/**
 * Page title with the page actions. The actions sit under the title on phones
 * and wrap when they do not fit.
 */
export default function PageHeader({
    title,
    actions,
}: {
    title: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <Stack
            direction={{ xs: 'column', sm: 'row' }}
            spacing={1}
            useFlexGap
            sx={{
                mb: 2,
                alignItems: { xs: 'flex-start', sm: 'center' },
                justifyContent: 'space-between',
            }}
        >
            <Typography variant="h5" component="h1">
                {title}
            </Typography>
            {actions && (
                <Stack
                    direction="row"
                    spacing={1}
                    useFlexGap
                    sx={{ flexWrap: 'wrap' }}
                >
                    {actions}
                </Stack>
            )}
        </Stack>
    );
}
