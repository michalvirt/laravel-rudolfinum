import { Box } from '@mui/material';
import type { ReactNode } from 'react';

/**
 * Centered page wrapper with responsive horizontal padding. `maxWidth` is in
 * pixels (or any CSS width).
 */
export default function PageContainer({
    maxWidth = 1600,
    children,
}: {
    maxWidth?: number | string;
    children: ReactNode;
}) {
    return (
        <Box
            sx={{
                maxWidth,
                mx: 'auto',
                px: { xs: 1.5, sm: 2 },
                py: 2,
            }}
        >
            {children}
        </Box>
    );
}
