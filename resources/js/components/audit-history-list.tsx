import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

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
                    <li key={entry.id} className="flex flex-col gap-1 p-3">
                        <div className="flex flex-wrap gap-x-3 text-sm">
                            <span className="font-medium">{entry.event}</span>
                            <span>{entry.user}</span>
                            <span className="text-muted-foreground" dir="ltr">
                                {entry.at}
                            </span>
                        </div>
                        {entry.changes.map((change) => (
                            <div key={change.field} className="text-sm">
                                {change.field}: {change.old} ← {change.new}
                            </div>
                        ))}
                    </li>
                ))}
            </ul>
            <div className="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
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
                    disabled={!history.has_more}
                    onClick={() => go(history.page + 1)}
                >
                    التالي
                </Button>
            </div>
        </div>
    );
}
