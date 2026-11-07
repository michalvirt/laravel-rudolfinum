import { TextField } from '@mui/material';
import { usePage } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import type { Locale } from '@/types';

/**
 * Select of the languages of the application, named in the language itself.
 * It is a field of a form (`name="locale"`), so it is saved with the form.
 */
export default function LanguageSelect({
    defaultValue,
    error,
}: {
    defaultValue: Locale;
    error?: string;
}) {
    const { t } = useTranslation();
    const { locales } = usePage().props;

    return (
        <TextField
            select
            name="locale"
            label={t('profile.edit.language')}
            defaultValue={defaultValue}
            error={Boolean(error)}
            helperText={error ?? t('profile.edit.language_help')}
            slotProps={{
                select: { native: true },
                inputLabel: { shrink: true },
            }}
        >
            {locales.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </TextField>
    );
}
