import { Dialog, useMediaQuery } from '@mui/material';
import type { DialogProps } from '@mui/material';
import type { Theme } from '@mui/material/styles';
import { phoneLandscapeQuery } from '@/hooks/use-drawer-layout';

/**
 * Dialog that is full-screen on phones (below `sm`), uses compact paddings in
 * phone landscape and keeps its actions visible while the content scrolls.
 * Form elements directly inside the dialog take part in that layout.
 */
export default function ResponsiveDialog({
    fullWidth = true,
    maxWidth = 'sm',
    sx,
    ...props
}: DialogProps) {
    const isPhone = useMediaQuery((theme: Theme) =>
        theme.breakpoints.down('sm'),
    );

    return (
        <Dialog
            fullWidth={fullWidth}
            maxWidth={maxWidth}
            fullScreen={isPhone}
            sx={[
                {
                    '& .MuiDialog-paper > form': {
                        display: 'flex',
                        flexDirection: 'column',
                        flex: '1 1 auto',
                        minHeight: 0,
                    },
                    '& .MuiDialogActions-root': {
                        flexShrink: 0,
                        bgcolor: 'background.paper',
                    },
                    [`@media ${phoneLandscapeQuery}`]: {
                        '& .MuiDialog-paper:not(.MuiDialog-paperFullScreen)': {
                            m: 1,
                            maxHeight: 'calc(100% - 16px)',
                        },
                        '& .MuiDialogTitle-root': { py: 1 },
                        '& .MuiDialogContent-root': { py: 1 },
                        '& .MuiDialogActions-root': { py: 0.5 },
                    },
                },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
            {...props}
        />
    );
}
