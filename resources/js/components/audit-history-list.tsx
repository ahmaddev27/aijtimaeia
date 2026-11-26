import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';

export type HistoryEntry = {
    id: number;
    at: string | null;
    user: string;
    event: string;
    changes: { field: string; old: string; new: string }[];
};

export type PagedHistory = {
    data: HistoryEntry[];
    page: number;
    has_more: boolean;
};

type Props = {
    history: PagedHistory;
    /** The deferred prop to reload and the query parameter that carries the page. */
    prop: string;
    param: string;
};

function Changes({ changes }: { changes: HistoryEntry['changes'] }) {
    if (changes.length === 0) {
        return null;
    }

    return (
        <>
            <table className="hidden w-full text-sm md:table">
                <thead className="text-muted-foreground">
                    <tr>
                        <th className="py-1 text-start font-medium">الحقل</th>
                        <th className="py-1 text-start font-medium">قبل</th>
                        <th className="py-1 text-start font-medium">بعد</th>
                    </tr>
                </thead>
                <tbody>
                    {changes.map((change) => (
                        <tr key={change.field} className="border-t">
                            <td className="py-1.5 pe-3 font-medium">
                                {change.field}
                            </td>
                            <td className="py-1.5 pe-3 text-muted-foreground">
                                {change.old}
                            </td>
                            <td className="py-1.5">{change.new}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <dl className="space-y-2 text-sm md:hidden">
                {changes.map((change) => (
                    <div key={change.field} className="rounded-md bg-muted/50 p-2">
                        <dt className="font-medium">{change.field}</dt>
                        <dd className="text-muted-foreground">
                            قبل: {change.old}
                        </dd>
                        <dd>بعد: {change.new}</dd>
                    </div>
                ))}
            </dl>
        </>
    );
}

/** The audit entries of one record, newest first, with a pager that reloads only the history prop. */
export function AuditHistoryList({ history, prop, param }: Props) {
    const go = (page: number) =>
        router.get(
            window.location.pathname,
            { [param]: page },
            {
                only: [prop],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    return (
        <div className="flex flex-col gap-3">
            {history.data.length === 0 && (
                <p className="text-muted-foreground">لا توجد تعديلات مسجلة.</p>
            )}
            <ul className="divide-y rounded-md border">
                {history.data.map((entry) => (
                    <li key={entry.id} className="flex flex-col gap-2 p-3">
                        <div className="flex flex-wrap gap-x-3 text-sm">
                            <span className="font-medium">{entry.event}</span>
                            <span>{entry.user}</span>
                            <bdi
                                dir="ltr"
                                className="text-muted-foreground tabular-nums"
                            >
                                {entry.at}
                            </bdi>
                        </div>
                        <Changes changes={entry.changes} />
                    </li>
                ))}
            </ul>
            <div className="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    icon={actionIcons.back}
                    disabled={history.page <= 1}
                    onClick={() => go(history.page - 1)}
                >
                    السابق
                </Button>
                <span className="text-sm text-muted-foreground">
                    صفحة {history.page}
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    icon={actionIcons.next}
                    disabled={!history.has_more}
                    onClick={() => go(history.page + 1)}
                >
                    التالي
                </Button>
            </div>
        </div>
    );
}
