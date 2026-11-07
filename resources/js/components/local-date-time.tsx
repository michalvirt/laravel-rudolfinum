import { useEffect, useState } from 'react';
import { useTranslation } from '@/hooks/use-translation';

/**
 * A date and time in the time zone of the browser, formatted for the active
 * language. The server render and the first client render both use UTC, so
 * hydration never mismatches when the server and the browser are in different
 * time zones; the local time follows right after mount.
 */
export default function LocalDateTime({ value }: { value: string | null }) {
    const { formatDateTime } = useTranslation();
    const [isLocal, setIsLocal] = useState(false);

    useEffect(() => setIsLocal(true), []);

    if (value === null) {
        return <>-</>;
    }

    return (
        <>{formatDateTime(value, { timeZone: isLocal ? undefined : 'UTC' })}</>
    );
}
