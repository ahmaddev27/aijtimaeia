import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { actionIcons } from '@/lib/action-icons';
import { fetchDifferences } from '@/lib/saved-lists';
import type { ListRow, RowDifference } from '@/lib/saved-lists';
import { settle } from '@/routes/saved-lists/rows/differences';
import {
    Loading,
    ROW_DIALOG_CLASS,
    useLoaded,
    useRowWrite,
    WriteError,
} from './dialog-parts';
import { FileNumber } from './file-value';

type Props = { listId: number; row: ListRow; onClose: () => void };

function Difference({
    difference,
    checked,
    disabled,
    onCheckedChange,
}: {
    difference: RowDifference;
    checked: boolean;
    disabled: boolean;
    onCheckedChange: (checked: boolean) => void;
}) {
    const id = `difference-${difference.field}`;

    return (
        <li className="space-y-1 rounded-lg border p-3 text-sm">
            <div className="flex min-h-11 items-center gap-2">
                {difference.can_apply && (
                    <Checkbox
                        id={id}
                        checked={checked}
                        disabled={disabled}
                        onCheckedChange={(value) =>
                            onCheckedChange(value === true)
                        }
                    />
                )}
                <Label
                    htmlFor={difference.can_apply ? id : undefined}
                    className="flex min-h-11 flex-1 items-center font-bold"
                >
                    {difference.label}
                </Label>
            </div>
            <dl className="grid grid-cols-2 gap-2">
                <div className="min-w-0">
                    <dt className="text-xs text-muted-foreground">في الملف</dt>
                    <dd className="break-words">
                        <FileNumber value={difference.file} />
                    </dd>
                </div>
                <div className="min-w-0">
                    <dt className="text-xs text-muted-foreground">في الهيكل</dt>
                    <dd className="break-words">
                        {difference.structure ? (
                            <FileNumber value={difference.structure} />
                        ) : (
                            'غير مسجل'
                        )}
                    </dd>
                </div>
            </dl>
            {difference.why_not && (
                <p className="text-muted-foreground">{difference.why_not}</p>
            )}
        </li>
    );
}

/** Who the person is: the name in the file is often the shorter one, so replacing either takes a tick by the user. */
const IDENTITY_FIELDS = ['name', 'national_id'];

const replacesIdentity = (item: RowDifference): boolean =>
    IDENTITY_FIELDS.includes(item.field) && item.structure !== null;

/** The other fields that can be applied start ticked; what is not ticked is kept here. */
function Choice({
    fields,
    url,
    write,
}: {
    fields: RowDifference[];
    url: string;
    write: ReturnType<typeof useRowWrite>;
}) {
    const [left, setLeft] = useState<string[]>(() =>
        fields.filter(replacesIdentity).map((item) => item.field),
    );
    const [pressed, setPressed] = useState<'apply' | 'keep'>('apply');
    const apply = fields
        .filter((item) => item.can_apply && !left.includes(item.field))
        .map((item) => item.field);

    const send = (next: 'apply' | 'keep') => {
        setPressed(next);
        router.put(
            url,
            { apply: next === 'apply' ? apply : [] },
            write.options,
        );
    };

    const toggle = (field: string, checked: boolean) =>
        setLeft((before) =>
            checked
                ? before.filter((item) => item !== field)
                : [...before, field],
        );

    return (
        <>
            {fields.length === 0 && (
                <p className="text-sm">لا يوجد اختلاف الآن.</p>
            )}
            <ul className="space-y-2">
                {fields.map((item) => (
                    <Difference
                        key={item.field}
                        difference={item}
                        checked={!left.includes(item.field)}
                        disabled={write.busy}
                        onCheckedChange={(checked) =>
                            toggle(item.field, checked)
                        }
                    />
                ))}
            </ul>
            <div className="flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.cancel}
                    loading={write.busy && pressed === 'keep'}
                    disabled={write.busy}
                    onClick={() => send('keep')}
                >
                    إبقاء بيانات الهيكل
                </Button>
                <Button
                    type="button"
                    className="min-h-11"
                    icon={actionIcons.confirm}
                    loading={write.busy && pressed === 'apply'}
                    disabled={write.busy || apply.length === 0}
                    onClick={() => send('apply')}
                >
                    اعتماد بيانات الملف
                </Button>
            </div>
        </>
    );
}

/** Where the file and the registry disagree about one linked row. Mounted per row. */
export function DifferencesDialog({ listId, row, onClose }: Props) {
    const load = useCallback(
        () => fetchDifferences(listId, row.id),
        [listId, row.id],
    );
    const { data, error, retry } = useLoaded(load);
    const write = useRowWrite(onClose);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                data-sheet
                lockWhileBusy={write.busy}
                className={ROW_DIALOG_CLASS}
            >
                <DialogHeader>
                    <DialogTitle>بياناته مختلفة</DialogTitle>
                    <DialogDescription>
                        السطر <LtrText>{row.row_number}</LtrText>:{' '}
                        {row.person?.name ?? row.name}
                    </DialogDescription>
                </DialogHeader>
                {write.error && <WriteError message={write.error} />}
                {data ? (
                    <Choice
                        fields={data.fields}
                        url={settle.url({ list: listId, row: row.id })}
                        write={write}
                    />
                ) : (
                    <Loading
                        label="تجري قراءة الاختلاف"
                        error={error}
                        onRetry={retry}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
