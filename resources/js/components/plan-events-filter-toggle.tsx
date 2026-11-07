import { router } from '@inertiajs/react';
import { ToggleButton, ToggleButtonGroup } from '@mui/material';
import updateEventsFilter from '@/actions/App/Http/Controllers/PlanCalendarEventsFilterController';
import { useTranslation } from '@/hooks/use-translation';
import type { PlanEventsFilter } from '@/types';

const chooseEventsFilter = (value: PlanEventsFilter): void => {
    router
        .optimistic<{ eventsFilter: PlanEventsFilter }>(() => ({
            eventsFilter: value,
        }))
        .put(
            updateEventsFilter().url,
            { events_filter: value },
            { preserveScroll: true, preserveState: true },
        );
};

/**
 * Switch between the events of the logged in user and all events. The choice is
 * kept by the server in the session. Full width with tall buttons on phones, a
 * compact group from `sm` up.
 */
export default function PlanEventsFilterToggle({
    value,
}: {
    value: PlanEventsFilter;
}) {
    const { t } = useTranslation();
    const options: { value: PlanEventsFilter; label: string }[] = [
        { value: 'mine', label: t('plan_events_filter.mine') },
        { value: 'all', label: t('plan_events_filter.all') },
    ];

    return (
        <ToggleButtonGroup
            exclusive
            color="primary"
            value={value}
            aria-label={t('plan_events_filter.aria_label')}
            data-testid="plan-events-filter"
            onChange={(_, chosen: PlanEventsFilter | null) => {
                if (chosen !== null && chosen !== value) {
                    chooseEventsFilter(chosen);
                }
            }}
            sx={{
                width: { xs: '100%', sm: 'auto' },
                flexBasis: { xs: '100%', sm: 'auto' },
                '& .MuiToggleButton-root': {
                    flex: { xs: 1, sm: '0 0 auto' },
                    minHeight: { xs: 48, sm: 44 },
                    px: 2,
                    textTransform: 'none',
                    whiteSpace: 'nowrap',
                    '&.Mui-selected': {
                        bgcolor: 'primary.main',
                        color: 'primary.contrastText',
                        '&:hover': { bgcolor: 'primary.dark' },
                    },
                },
            }}
        >
            {options.map((option) => (
                <ToggleButton key={option.value} value={option.value}>
                    {option.label}
                </ToggleButton>
            ))}
        </ToggleButtonGroup>
    );
}
