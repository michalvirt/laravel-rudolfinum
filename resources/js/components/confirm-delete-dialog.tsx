import type { Form } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Asks for a confirmation and submits the delete form. With `errorField` the
 * validation error of that field is shown in the dialog.
 */
export default function ConfirmDeleteDialog({
    title,
    form,
    errorField,
    onClose,
    children,
}: {
    title: string;
    form: Pick<ComponentProps<typeof Form>, 'action' | 'method'>;
    errorField?: string;
    onClose: () => void;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <ConfirmDialog
            title={title}
            confirmLabel={t('common.delete')}
            confirmColor="error"
            form={form}
            errorField={errorField}
            onClose={onClose}
        >
            {children}
        </ConfirmDialog>
    );
}
