import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { FormEvent } from 'react';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import {
    fetchCandidates,
    listErrorMessage,
    searchRegistry,
} from '@/lib/saved-lists';
import type { Candidates, Card, ListRow, Search } from '@/lib/saved-lists';
import { show as personShow } from '@/routes/persons';
import { add, link } from '@/routes/saved-lists/rows';
import {
    Loading,
    ROW_DIALOG_CLASS,
    useLoaded,
    useRowWrite,
    WriteError,
} from './dialog-parts';
import { RowValues } from './file-value';

/** Why the dialog was opened: it offers only what serves that. */
export type SettleMode = 'choose' | 'add' | 'link';

const TITLES: Record<SettleMode, string> = {
    choose: 'من صاحب هذا الاسم؟',
    add: 'إضافة إلى الهيكل',
    link: 'ربط بشخص موجود',
};

type Props = {
    listId: number;
    row: ListRow;
    mode: SettleMode;
    onClose: () => void;
};

type Choice = { relation?: string | null; holds_id?: boolean };

function PersonCard({
    card,
    disabled,
    onPick,
}: {
    card: Card & Choice;
    disabled: boolean;
    onPick: (personId: number) => void;
}) {
    return (
        <li className="space-y-2 rounded-lg border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium break-words">{card.name}</span>
                {card.holds_id && (
                    <Badge variant="warning">يحمل رقم الهوية</Badge>
                )}
                {card.relation && (
                    <Badge variant="neutral">{card.relation}</Badge>
                )}
                {card.deleted && (
                    <Badge variant="danger">محذوف من الهيكل</Badge>
                )}
            </div>
            <p className="text-muted-foreground">
                الهوية: <LtrText>{card.national_id ?? '—'}</LtrText>، تاريخ
                الميلاد: <LtrText>{card.birth_date ?? '—'}</LtrText>، الجوال:{' '}
                <LtrText>{card.phone ?? '—'}</LtrText>، المحافظة:{' '}
                {card.governorate ?? '—'}
            </p>
            {!card.deleted && (
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        className="min-h-11"
                        icon={actionIcons.confirm}
                        disabled={disabled}
                        aria-label={`هذا هو: ${card.name}`}
                        onClick={() => onPick(card.person_id)}
                    >
                        هذا هو
                    </Button>
                    <a
                        href={personShow.url(card.person_id)}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex min-h-11 items-center text-primary underline-offset-4 hover:underline"
                    >
                        فتح الملف
                        <span className="sr-only">
                            {' '}
                            {card.name} (يفتح في تبويب جديد)
                        </span>
                    </a>
                </div>
            )}
        </li>
    );
}

function Nearest({
    data,
    disabled,
    onPick,
}: {
    data: Candidates;
    disabled: boolean;
    onPick: (personId: number) => void;
}) {
    return (
        <section aria-label="أقرب الأسماء في الهيكل" className="space-y-2">
            <h3 className="text-sm font-bold">أقرب الأسماء في الهيكل</h3>
            {data.candidates.length === 0 && data.outside.length === 0 && (
                <p className="text-sm">لا يوجد اسم قريب</p>
            )}
            <ul className="space-y-2">
                {data.candidates.map((card) => (
                    <PersonCard
                        key={card.person_id}
                        card={card}
                        disabled={disabled}
                        onPick={onPick}
                    />
                ))}
                {data.outside.map((item, index) => (
                    <li
                        key={`outside-${index}`}
                        className="rounded-lg border border-dashed p-3 text-sm"
                    >
                        سجل خارج الهيكل:{' '}
                        {item.name ?? 'لا تملك صلاحية رؤيته'}
                        {item.relation && ` (${item.relation})`}
                    </li>
                ))}
            </ul>
            {data.more > 0 && (
                <p className="text-sm text-muted-foreground">
                    ويوجد {formatNumber(data.more)} غيرهم، استعمل البحث
                </p>
            )}
        </section>
    );
}

function RegistrySearch({
    listId,
    rowId,
    disabled,
    onPick,
}: {
    listId: number;
    rowId: number;
    disabled: boolean;
    onPick: (personId: number) => void;
}) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState<Search | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const run = async (event: FormEvent) => {
        event.preventDefault();

        if (q.trim() === '' || busy) {
            return;
        }

        setBusy(true);
        setError(null);

        try {
            setFound(await searchRegistry(listId, rowId, q.trim()));
        } catch (thrown) {
            setFound(null);
            setError(listErrorMessage(thrown));
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className="space-y-2">
            <form role="search" onSubmit={run} className="flex gap-2">
                <Input
                    value={q}
                    maxLength={100}
                    aria-label="ابحث في الهيكل"
                    placeholder="ابحث في الهيكل"
                    className="min-h-11 min-w-0"
                    onChange={(event) => setQ(event.target.value)}
                />
                <Button
                    type="submit"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.search}
                    loading={busy}
                >
                    بحث
                </Button>
            </form>
            {error && <AppAlert tone="error">{error}</AppAlert>}
            {found?.hint && (
                <p role="status" className="text-sm text-muted-foreground">
                    {found.hint}
                </p>
            )}
            {found && found.results.length === 0 && !found.hint && (
                <p role="status" className="text-sm">
                    لا توجد نتائج في الهيكل
                </p>
            )}
            <ul className="space-y-2">
                {found?.results.map((card) => (
                    <PersonCard
                        key={card.person_id}
                        card={card}
                        disabled={disabled}
                        onPick={onPick}
                    />
                ))}
            </ul>
        </section>
    );
}

function NewPerson({
    data,
    disabled,
    onAdd,
}: {
    data: Candidates;
    disabled: boolean;
    onAdd: (withId: boolean, confirmed: boolean) => void;
}) {
    const confirm = useConfirm();
    const near = data.candidates.length + data.outside.length > 0;

    const addWithId = async () => {
        const sure =
            !near ||
            (await confirm({
                title: 'إضافة إلى الهيكل',
                description: 'يوجد أسماء قريبة. هل أنت متأكد أنه ليس منها؟',
                confirmLabel: 'إضافة',
                confirmIcon: actionIcons.addPerson,
                tone: 'warning',
            }));

        if (sure) {
            onAdd(true, false);
        }
    };

    const addWithoutId = async () => {
        const holder = data.add.holder ?? 'سجل لا تملك صلاحية رؤيته';
        const sure = await confirm({
            title: 'إضافة بدون رقم الهوية',
            description: `رقم الهوية في الملف مسجل لـ «${holder}». سيضاف هذا الاسم بلا رقم هوية، ويبقى الرقم في سطر الكشف فقط.`,
            confirmLabel: 'إضافة',
            confirmIcon: actionIcons.addPerson,
            tone: 'warning',
        });

        if (sure) {
            onAdd(false, true);
        }
    };

    return (
        <section className="space-y-2 border-t pt-3">
            {data.add.blocked && (
                <AppAlert tone="info">{data.add.blocked}</AppAlert>
            )}
            <div className="flex flex-wrap gap-2">
                {data.add.with_id && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        icon={actionIcons.addPerson}
                        disabled={disabled}
                        onClick={() => void addWithId()}
                    >
                        إضافة إلى الهيكل
                    </Button>
                )}
                {data.add.without_id && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        icon={actionIcons.addPerson}
                        disabled={disabled}
                        onClick={() => void addWithoutId()}
                    >
                        إضافة بدون رقم الهوية
                    </Button>
                )}
            </div>
        </section>
    );
}

/** Who a waiting row is: a record of the registry, or a new one. Mounted per row. */
export function SettleDialog({ listId, row, mode, onClose }: Props) {
    const load = useCallback(
        () => fetchCandidates(listId, row.id),
        [listId, row.id],
    );
    const { data, error, retry } = useLoaded(load);
    const write = useRowWrite(onClose);
    const target = { list: listId, row: row.id };

    const pick = (personId: number) =>
        router.put(link.url(target), { person_id: personId }, write.options);

    const addNew = (withId: boolean, confirmed: boolean) =>
        router.post(
            add.url(target),
            { with_id: withId, confirmed },
            write.options,
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                data-sheet
                lockWhileBusy={write.busy}
                className={ROW_DIALOG_CLASS}
            >
                <DialogHeader>
                    <DialogTitle>{TITLES[mode]}</DialogTitle>
                    <DialogDescription>
                        السطر <LtrText>{row.row_number}</LtrText>:{' '}
                        {row.wait?.label}
                    </DialogDescription>
                </DialogHeader>
                <RowValues
                    row={row}
                    withName
                    className="rounded-lg bg-muted/50 p-3"
                />
                {write.error && <WriteError message={write.error} />}
                {write.busy && (
                    <p role="status" className="text-sm">
                        يجري الحفظ، انتظر قليلاً.
                    </p>
                )}
                {!data && (
                    <Loading
                        label="يجري البحث عن أقرب الأسماء"
                        error={error}
                        onRetry={retry}
                    />
                )}
                {data && (
                    <Nearest data={data} disabled={write.busy} onPick={pick} />
                )}
                {mode !== 'add' && (
                    <RegistrySearch
                        listId={listId}
                        rowId={row.id}
                        disabled={write.busy}
                        onPick={pick}
                    />
                )}
                {data && mode !== 'link' && (
                    <NewPerson
                        data={data}
                        disabled={write.busy}
                        onAdd={addNew}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
