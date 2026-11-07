import { Form } from '@inertiajs/react';
import {
    Alert,
    Button,
    DialogActions,
    DialogContent,
    DialogContentText,
    DialogTitle,
    Stack,
} from '@mui/material';
import type { ButtonProps } from '@mui/material';
import type { ComponentProps, ReactNode } from 'react';
import ResponsiveDialog from '@/components/responsive-dialog';
import { useTranslation } from '@/hooks/use-translation';

type ConfirmDialogProps = {
    title: string;
    confirmLabel: string;
    confirmColor?: ButtonProps['color'];
    cancelLabel?: string;
    /** Larger buttons (at least 48px tall) for confirmations used on touch devices. */
    largeButtons?: boolean;
    /** Submits this Inertia form when confirmed. Closes the dialog on success. */
    form?: Pick<ComponentProps<typeof Form>, 'action' | 'method'>;
    /** Called when confirmed, for confirmations that do not submit a form. */
    onConfirm?: () => void;
    /** With `form`, the validation error of that field is shown in the dialog. */
    errorField?: string;
    onClose: () => void;
    children: ReactNode;
};

function ConfirmDialogBody({
    title,
    confirmLabel,
    confirmColor = 'primary',
    cancelLabel,
    largeButtons = false,
    error,
    processing,
    onConfirm,
    onClose,
    children,
}: Pick<
    ConfirmDialogProps,
    | 'title'
    | 'confirmLabel'
    | 'confirmColor'
    | 'cancelLabel'
    | 'largeButtons'
    | 'onConfirm'
    | 'onClose'
    | 'children'
> & { error?: string; processing: boolean }) {
    const { t } = useTranslation();

    return (
        <>
            <DialogTitle>{title}</DialogTitle>
            <DialogContent>
                <Stack spacing={2}>
                    <DialogContentText component="div">
                        {children}
                    </DialogContentText>
                    {error && <Alert severity="error">{error}</Alert>}
                </Stack>
            </DialogContent>
            <DialogActions>
                <Button
                    size={largeButtons ? 'large' : 'medium'}
                    sx={largeButtons ? { minHeight: 48 } : undefined}
                    onClick={onClose}
                >
                    {cancelLabel ?? t('common.cancel')}
                </Button>
                <Button
                    size={largeButtons ? 'large' : 'medium'}
                    sx={largeButtons ? { minHeight: 48 } : undefined}
                    type={onConfirm ? 'button' : 'submit'}
                    color={confirmColor}
                    variant="contained"
                    disabled={processing}
                    onClick={onConfirm}
                >
                    {confirmLabel}
                </Button>
            </DialogActions>
        </>
    );
}

/**
 * Asks for a confirmation. Either submits an Inertia form (`form`) or calls
 * `onConfirm`. Full-screen on phones.
 */
export default function ConfirmDialog({
    form,
    errorField,
    ...props
}: ConfirmDialogProps) {
    return (
        <ResponsiveDialog open onClose={props.onClose} maxWidth="xs">
            {form ? (
                <Form {...form} onSuccess={props.onClose}>
                    {({ errors, processing }) => (
                        <ConfirmDialogBody
                            {...props}
                            error={errorField ? errors[errorField] : undefined}
                            processing={processing}
                        />
                    )}
                </Form>
            ) : (
                <ConfirmDialogBody {...props} processing={false} />
            )}
        </ResponsiveDialog>
    );
}
