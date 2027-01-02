import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { FormEvent } from 'react';
import { AppAlert } from '@/components/app-alert';
import { FormDialog } from '@/components/form-dialog';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCloseNames } from '@/hooks/use-close-names';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import { postLookup } from '@/lib/case-study';
import type { CloseName } from '@/lib/close-names';
import { search, update } from '@/routes/case-studies/person';
import { CloseNamesPanel } from './close-names-panel';

type Person = { id: number; name: string };

const TEXTS = {
    empty: 'لا يوجد اسم قريب في الهيكل.',
    found: 'اختر الاسم المطلوب من القائمة.',
};

type Props = { studyId: number; person: Person };

type DialogProps = Props & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

function Comparison({
    current,
    chosen,
}: {
    current: string;
    chosen: CloseName;
}) {
    return (
        <dl className="grid gap-1 rounded-md border p-3 text-sm">
            <div className="flex flex-wrap gap-x-2">
                <dt className="text-muted-foreground">الاسم الحالي:</dt>
                <dd className="font-medium">{current}</dd>
            </div>
            <div className="flex flex-wrap gap-x-2">
                <dt className="text-muted-foreground">الاسم الجديد:</dt>
                <dd className="font-medium">
                    {chosen.full_name}{' '}
                    <LtrText>{chosen.national_id || '—'}</LtrText>
                </dd>
            </div>
        </dl>
    );
}

function ReplaceForm({ studyId, person, open, onOpenChange }: DialogProps) {
    const [typed, setTyped] = useState('');
    const [chosen, setChosen] = useState<CloseName | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const fetchNames = useCallback(
        async (name: string, signal?: AbortSignal) => {
            const answer = await postLookup<{ names: CloseName[] }>(
                search.url(studyId),
                { name },
                signal,
            );

            return answer.names;
        },
        [studyId],
    );
    const found = useCloseNames(typed, open, fetchNames);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!chosen || processing) {
            return;
        }

        router.put(
            update.url(studyId),
            { person_id: chosen.id, seen_person_id: person.id },
            {
                onStart: () => setProcessing(true),
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !processing && onOpenChange(next)}
            onSubmit={submit}
            title="استبدال الاسم"
            description={`صاحب الدراسة الآن: ${person.name}. يبقى المبلغ ورقم الدراسة وتاريخها كما هي.`}
            submitLabel="تأكيد الاستبدال"
            submitIcon={actionIcons.confirm}
            processing={processing}
            submitDisabled={chosen === null}
        >
            {error && <AppAlert tone="error">{error}</AppAlert>}
            <label className="grid gap-2 text-sm font-medium">
                اكتب الاسم الجديد
                <Input
                    value={typed}
                    maxLength={190}
                    autoComplete="off"
                    className="min-h-11"
                    onChange={(event) => {
                        setTyped(event.target.value);
                        setChosen(null);
                        setError(null);
                    }}
                />
            </label>
            {chosen ? (
                <Comparison current={person.name} chosen={chosen} />
            ) : (
                <CloseNamesPanel
                    status={found.status}
                    rows={found.rows}
                    error={found.error}
                    governorates={[]}
                    choosing={null}
                    onChoose={setChosen}
                    texts={TEXTS}
                />
            )}
        </FormDialog>
    );
}

/** The form is mounted keyed by the opening, so each opening starts empty. */
function ReplaceDialog(props: DialogProps) {
    const exit = useDialogExit(props.open ? true : null);

    return <ReplaceForm key={exit.session} {...props} />;
}

/** «استبدال الاسم»: gives the study to another person of the structure. */
export function ReplacePersonButton(props: Props) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.apply}
                onClick={() => setOpen(true)}
            >
                استبدال الاسم
            </Button>
            <ReplaceDialog {...props} open={open} onOpenChange={setOpen} />
        </>
    );
}
