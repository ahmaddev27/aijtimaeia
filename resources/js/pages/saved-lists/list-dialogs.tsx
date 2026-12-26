import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { DatePicker } from '@/components/date-picker';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import type { ListRow } from '@/lib/saved-lists';
import { update } from '@/routes/saved-lists';
import { update as updateRow } from '@/routes/saved-lists/rows';

/** A dialog that sends one value and closes only when the server accepted it. */
function useDialogSave(onDone: () => void) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const options = {
        preserveState: true,
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: onDone,
        onError: (errors: Record<string, string>) =>
            setError(Object.values(errors)[0]),
    };

    return { busy, error, options };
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
                error={save.error}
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

export function DateDialog({
    listId,
    row,
    dateLabel,
    onClose,
}: {
    listId: number;
    row: ListRow;
    dateLabel: string;
    onClose: () => void;
}) {
    const save = useDialogSave(onClose);

    // Read from the form, not from state: the picker reports complete dates only, and a half-typed
    // one must reach the server so that it is refused instead of erasing the stored date.
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const typed = String(
            new FormData(event.currentTarget).get('event_date') ?? '',
        );
        router.patch(
            updateRow.url({ list: listId, row: row.id }),
            { event_date: typed === '' ? null : typed },
            save.options,
        );
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="تعديل التاريخ"
            description={`${row.name ?? '—'}، السطر ${row.row_number}`}
            processing={save.busy}
            onSubmit={submit}
        >
            <FormField
                label={dateLabel}
                htmlFor="row-date"
                error={save.error}
                hint="اترك الحقل فارغاً إذا كان التاريخ غير معروف."
            >
                <DatePicker
                    id="row-date"
                    name="event_date"
                    defaultValue={row.event_date}
                    notAfterToday
                />
            </FormField>
        </FormDialog>
    );
}
