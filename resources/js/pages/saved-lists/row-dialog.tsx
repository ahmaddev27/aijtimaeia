import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AppAlert } from '@/components/app-alert';
import { DatePicker } from '@/components/date-picker';
import { FormDialog } from '@/components/form-dialog';
import { FormField, FormGrid } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { ROW_FIELDS } from '@/lib/saved-lists';
import type { ListRow } from '@/lib/saved-lists';
import { update } from '@/routes/saved-lists/rows';
import { useDialogSave } from './list-dialogs';

type Props = { listId: number; row: ListRow; onClose: () => void };

// Read from the form, not from state: the date picker reports complete dates only, and a half-typed
// one must reach the server so that it is refused instead of erasing the stored date.
function valuesOf(form: HTMLFormElement): Record<string, string | null> {
    const data = new FormData(form);

    return Object.fromEntries(
        [...ROW_FIELDS.map(({ key }) => key), 'event_date'].map((key) => {
            const typed = String(data.get(key) ?? '').trim();

            return [key, typed === '' ? null : typed];
        }),
    );
}

/** Corrects what the file wrote on a row; nothing of the registry changes here. */
export function RowDialog({ listId, row, onClose }: Props) {
    const save = useDialogSave(onClose);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.patch(
            update.url({ list: listId, row: row.id }),
            valuesOf(event.currentTarget),
            save.options,
        );
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="تعديل بيانات السطر"
            description={`${row.name ?? '—'}، السطر ${row.row_number}`}
            processing={save.busy}
            onSubmit={submit}
            size="lg"
        >
            {save.errors.row && (
                <AppAlert tone="error">{save.errors.row}</AppAlert>
            )}
            <FormGrid>
                {ROW_FIELDS.map(({ key, label, max }) => (
                    <FormField
                        key={key}
                        label={label}
                        htmlFor={`row-${key}`}
                        error={save.errors[key]}
                    >
                        <Input
                            id={`row-${key}`}
                            name={key}
                            defaultValue={row[key] ?? ''}
                            maxLength={max}
                            autoComplete="off"
                            className="min-h-11"
                        />
                    </FormField>
                ))}
                <FormField
                    label="التاريخ"
                    htmlFor="row-date"
                    error={save.errors.event_date}
                    hint="اترك الحقل فارغاً إذا كان التاريخ غير معروف."
                >
                    <DatePicker
                        id="row-date"
                        name="event_date"
                        defaultValue={row.event_date}
                        notAfterToday
                    />
                </FormField>
            </FormGrid>
        </FormDialog>
    );
}
