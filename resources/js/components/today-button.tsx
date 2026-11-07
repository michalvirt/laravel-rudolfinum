import { Link } from '@inertiajs/react';
import { Button } from '@mui/material';
import type { SxProps, Theme } from '@mui/material';
import { useTranslation } from '@/hooks/use-translation';

/**
 * The "Today" button of the month pages. It links to the current month and is
 * disabled while the current month is shown. The label follows the language of
 * the signed in user.
 */
export default function TodayButton({
    href,
    disabled = false,
    sx,
}: {
    href: string;
    disabled?: boolean;
    sx?: SxProps<Theme>;
}) {
    const { t } = useTranslation();

    return (
        <Button
            LinkComponent={Link}
            href={href}
            variant="outlined"
            disabled={disabled}
            sx={sx}
        >
            {t('common.today')}
        </Button>
    );
}
