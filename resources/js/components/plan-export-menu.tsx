import DownloadIcon from '@mui/icons-material/Download';
import { Box, Button, Menu, MenuItem, Typography } from '@mui/material';
import { useState } from 'react';
import exportPdf from '@/actions/App/Http/Controllers/PlanCalendarPdfExportController';
import exportXlsx from '@/actions/App/Http/Controllers/PlanCalendarXlsxExportController';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Menu with the XLSX and PDF export of the month shown on the page. The files
 * always hold all events of the month (the events filter does not apply). The
 * links are plain downloads, so they are not Inertia visits.
 */
export default function PlanExportMenu({ month }: { month: string }) {
    const { t } = useTranslation();
    const [anchor, setAnchor] = useState<HTMLElement | null>(null);
    const close = () => setAnchor(null);
    const query = { query: { month } };

    return (
        <>
            <Button
                variant="outlined"
                startIcon={<DownloadIcon />}
                aria-haspopup="menu"
                aria-controls={anchor ? 'plan-export-menu' : undefined}
                onClick={(event) => setAnchor(event.currentTarget)}
                sx={{ minHeight: 44, flexGrow: { xs: 1, sm: 0 } }}
            >
                {t('plan_export.button')}
            </Button>
            <Menu
                id="plan-export-menu"
                anchorEl={anchor}
                open={anchor !== null}
                onClose={close}
            >
                <Box sx={{ px: 2, py: 1, maxWidth: 260 }}>
                    <Typography
                        variant="caption"
                        sx={{ color: 'text.secondary' }}
                    >
                        {t('plan_export.hint')}
                    </Typography>
                </Box>
                <MenuItem
                    component="a"
                    href={exportXlsx(query).url}
                    download
                    onClick={close}
                    sx={{ minHeight: 48 }}
                >
                    XLSX
                </MenuItem>
                <MenuItem
                    component="a"
                    href={exportPdf(query).url}
                    download
                    onClick={close}
                    sx={{ minHeight: 48 }}
                >
                    PDF
                </MenuItem>
            </Menu>
        </>
    );
}
