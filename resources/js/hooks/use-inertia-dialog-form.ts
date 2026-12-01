import type { FormDataType } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { useCallback } from 'react';

type Method = 'post' | 'put' | 'patch' | 'delete';

/**
 * Inertia form for dialogs: closes on success, stays open on validation
 * errors (they render next to the fields) and resets when it closes.
 */
export function useInertiaDialogForm<TData extends FormDataType<TData>>(
    initial: TData,
    onClose: () => void,
) {
    const form = useForm<TData>(initial);
    const { reset, clearErrors } = form;

    const close = useCallback(() => {
        reset();
        clearErrors();
        onClose();
    }, [reset, clearErrors, onClose]);

    const resetForm = useCallback(() => {
        reset();
        clearErrors();
    }, [reset, clearErrors]);

    /** `onSuccess` replaces `close` for dialogs whose server redirect already picked the next page. */
    const submit = (
        method: Method,
        url: string,
        onSuccess: () => void = close,
    ) => form[method](url, { preserveScroll: true, onSuccess });

    return { form, submit, close, resetForm };
}
