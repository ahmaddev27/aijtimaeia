import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/saved-lists';

/** A form dialog that closes only when the server accepted what it sent. */
export function useDialogSave(onDone: () => void) {
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const options = {
        preserveState: true,
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: onDone,
        onError: setErrors,
    };

    return { busy, errors, options };
}

export function RenameDialog({
    listId,
    name,
    onClose,
}: {
    listId: number;
    name: string;
    onClose: () => void;
}) {
    const [next, setNext] = useState(name);
    const save = useDialogSave(onClose);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.patch(update.url(listId), { name: next }, save.options);
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="تعديل اسم الكشف"
            processing={save.busy}
            submitDisabled={next.trim() === ''}
            onSubmit={submit}
        >
            <FormField
                label="اسم الكشف"
                htmlFor="rename-list"
                error={save.errors.name}
                required
            >
                <Input
                    id="rename-list"
                    value={next}
                    maxLength={150}
                    autoComplete="off"
                    className="min-h-11"
                    onChange={(event) => setNext(event.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}
