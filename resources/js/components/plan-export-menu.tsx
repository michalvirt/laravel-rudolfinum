import DownloadIcon from '@mui/icons-material/Download';
import { Box, Button, Menu, MenuItem, Typography } from '@mui/material';
import { useState } from 'react';
import exportEditPdf from '@/actions/App/Http/Controllers/PlanCalendarEditPdfExportController';
import exportEditXlsx from '@/actions/App/Http/Controllers/PlanCalendarEditXlsxExportController';
import exportPdf from '@/actions/App/Http/Controllers/PlanCalendarPdfExportController';
import exportXlsx from '@/actions/App/Http/Controllers/PlanCalendarXlsxExportController';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Menu with the XLSX and PDF export of the month shown on the page. The files
 * always hold all events of the month (the events filter does not apply). With
 * `revealStaff` (the edit page) they list the staff even while it is hidden in
 * the view. The links are plain downloads, so they are not Inertia visits.
 */
export default function PlanExportMenu({
    month,
    revealStaff = false,
}: {
    month: string;
    revealStaff?: boolean;
}) {
    const { t } = useTranslation();
    const [anchor, setAnchor] = useState<HTMLElement | null>(null);
    const close = () => setAnchor(null);
    const query = { query: { month } };
    const xlsxUrl = (revealStaff ? exportEditXlsx : exportXlsx)(query).url;
    const pdfUrl = (revealStaff ? exportEditPdf : exportPdf)(query).url;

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
                    href={xlsxUrl}
                    download
                    onClick={close}
                    sx={{ minHeight: 48 }}
                >
                    XLSX
                </MenuItem>
                <MenuItem
                    component="a"
                    href={pdfUrl}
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
