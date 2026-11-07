import { Checkbox, Chip, FormControlLabel } from '@mui/material';
import { wrappingLabelSx } from '@/components/plan-object-chip';
import { useTranslation } from '@/hooks/use-translation';

/**
 * The "Ready to work" checkbox of a day. The user marks the days they are
 * available. The whole label is the tap target (at least 48px tall) and the
 * text follows the language of the signed in user.
 */
export default function ReadyToWorkCheckbox({
    checked,
    disabled = false,
    onChange,
}: {
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <FormControlLabel
            sx={{ m: 0, minHeight: 48, pr: 1, color: 'inherit' }}
            control={
                <Checkbox
                    color="success"
                    sx={{ ml: -1.5 }}
                    disabled={disabled}
                    checked={checked}
                    onChange={(event) => onChange(event.target.checked)}
                />
            }
            label={t('common.ready_to_work')}
            slotProps={{ typography: { variant: 'body2' } }}
        />
    );
}

/**
 * The "Ready to work" chip shown on the days the user marked. On a highlighted
 * row (today) it gets an outline so it stays readable on the colored
 * background.
 */
export function ReadyToWorkChip({
    highlighted = false,
}: {
    highlighted?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <Chip
            label={t('common.ready_to_work')}
            size="small"
            color="success"
            data-testid="calendar-ready-chip"
            sx={{
                ...wrappingLabelSx,
                ...(highlighted && {
                    border: 1,
                    borderColor: 'primary.contrastText',
                }),
            }}
        />
    );
}
