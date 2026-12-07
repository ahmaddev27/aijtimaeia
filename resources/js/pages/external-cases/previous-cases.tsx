import { Link } from '@inertiajs/react';
import { Amount } from '@/components/amount';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { show } from '@/routes/external-cases';
import type { PreviousCase } from './types';

/** The earlier cases of a person; an open one is drawn stronger because it may still be paid. */
export function PreviousCaseList({ cases }: { cases: PreviousCase[] }) {
    return (
        <ul className="grid gap-2">
            {cases.map((row) => (
                <li
                    key={row.id}
                    data-open={row.is_open ? 'true' : 'false'}
                    className={cn(
                        'flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border p-3 text-sm',
                        row.is_open &&
                            'border-destructive/50 bg-destructive/10 font-medium',
                    )}
                >
                    <Link
                        href={show(row.id)}
                        className="inline-flex min-h-11 items-center font-medium text-primary underline-offset-4 hover:underline"
                    >
                        <LtrText>{row.number}</LtrText>
                    </Link>
                    <LtrText>{row.date}</LtrText>
                    <Amount
                        amount={row.amount}
                        currency={row.currency_label}
                    />
                    <StatusBadge
                        status={row.status}
                        label={row.status_label}
                    />
                    {row.is_open && <Badge variant="neutral">حالة مفتوحة</Badge>}
                </li>
            ))}
        </ul>
    );
}

/** Warns about earlier cases; it never blocks the save. */
export function PreviousCasesAlert({ cases }: { cases: PreviousCase[] }) {
    if (cases.length === 0) {
        return null;
    }

    const open = cases.some((row) => row.is_open);

    return (
        <AppAlert
            tone={open ? 'error' : 'warning'}
            title={
                open
                    ? 'لهذا الشخص حالة مفتوحة لم تُغلق بعد'
                    : 'لهذا الشخص حالات سابقة'
            }
        >
            <PreviousCaseList cases={cases} />
        </AppAlert>
    );
}
