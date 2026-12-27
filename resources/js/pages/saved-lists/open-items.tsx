import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import type { ConfirmOptions } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { STATUS_LABELS } from '@/lib/saved-lists';
import type { RowStatus } from '@/lib/saved-lists';
import { addMissing, settleAll } from '@/routes/saved-lists';

type Action = 'add' | 'fill' | 'keep';

type Props = { listId: number; counts: Record<RowStatus, number> };

/** A question first, then one request at a time; the pressed button shows the wait. */
function useBulk() {
    const confirm = useConfirm();
    const [busy, setBusy] = useState<Action | null>(null);

    const ask = async (
        action: Action,
        options: ConfirmOptions,
        url: string,
        data: Record<string, string> = {},
    ) => {
        if (await confirm(options)) {
            router.post(url, data, {
                preserveScroll: true,
                onStart: () => setBusy(action),
                onFinish: () => setBusy(null),
            });
        }
    };

    return { busy, ask };
}

const OPEN: readonly RowStatus[] = ['missing', 'differs', 'choose'];

/** What still differs between the list and the registry, with what can be done for all of it at once. */
export function OpenItems({ listId, counts }: Props) {
    const bulk = useBulk();
    const open = OPEN.filter((status) => counts[status] > 0);

    if (open.length === 0) {
        return null;
    }

    const shared = (action: Action) => ({
        type: 'button' as const,
        className: 'min-h-11 h-auto whitespace-normal',
        loading: bulk.busy === action,
        disabled: bulk.busy !== null,
    });

    const add = () =>
        void bulk.ask(
            'add',
            {
                title: 'إضافة غير الموجودين إلى الهيكل؟',
                description: `يضاف إلى الهيكل كل سطر غير موجود فيه، وعددها ${formatNumber(counts.missing)}، بما في الملف من بيانات. ما يرفضه الهيكل يبقى في الكشف.`,
                confirmLabel: 'إضافة',
                confirmIcon: actionIcons.addPerson,
                tone: 'warning',
            },
            addMissing.url(listId),
        );
    const fill = () =>
        void bulk.ask(
            'fill',
            {
                title: 'إكمال الناقص في الهيكل من الملف؟',
                description:
                    'تؤخذ من الملف البيانات التي لا يحفظها الهيكل فقط. ما يختلف عن المحفوظ لا يتغير، ويبقى للمراجعة.',
                confirmLabel: 'إكمال',
                confirmIcon: actionIcons.confirm,
                tone: 'warning',
            },
            settleAll.url(listId),
            { mode: 'fill' },
        );
    const keep = () =>
        void bulk.ask(
            'keep',
            {
                title: 'إبقاء بيانات الهيكل للكل؟',
                description: `لا يتغير شيء في الهيكل، ولا تعود هذه الأسطر «${STATUS_LABELS.differs}»، وعددها ${formatNumber(counts.differs)}.`,
                confirmLabel: 'إبقاء',
                confirmIcon: actionIcons.confirm,
                tone: 'warning',
            },
            settleAll.url(listId),
            { mode: 'keep' },
        );

    return (
        <AppAlert tone="warning" title="في الكشف ما يحتاج معالجة">
            <p>
                {open
                    .map(
                        (status) =>
                            `${STATUS_LABELS[status]}: ${formatNumber(counts[status])}`,
                    )
                    .join('، ')}
                .
            </p>
            {(counts.missing > 0 || counts.differs > 0) && (
                <div className="flex flex-wrap gap-2 pt-2 text-foreground">
                    {counts.missing > 0 && (
                        <Button
                            {...shared('add')}
                            icon={actionIcons.addPerson}
                            onClick={add}
                        >
                            إضافة غير الموجودين إلى الهيكل (
                            {formatNumber(counts.missing)})
                        </Button>
                    )}
                    {counts.differs > 0 && (
                        <>
                            <Button
                                {...shared('fill')}
                                variant="outline"
                                icon={actionIcons.apply}
                                onClick={fill}
                            >
                                إكمال الناقص في الهيكل من الملف
                            </Button>
                            <Button
                                {...shared('keep')}
                                variant="outline"
                                icon={actionIcons.confirm}
                                onClick={keep}
                            >
                                إبقاء بيانات الهيكل للكل
                            </Button>
                        </>
                    )}
                </div>
            )}
        </AppAlert>
    );
}
