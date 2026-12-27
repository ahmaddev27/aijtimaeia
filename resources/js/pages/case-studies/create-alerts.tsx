import { Amount } from '@/components/amount';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { StatusBadge } from '@/components/status-badge';
import type { AlertRow, Martyr } from '@/lib/case-study';

function Rows({ rows }: { rows: AlertRow[] }) {
    return (
        <ul className="mt-2 grid gap-2">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border bg-background/60 p-3 text-sm"
                >
                    <span className="font-medium">
                        <LtrText>{row.number}</LtrText>
                    </span>
                    <LtrText>{row.date}</LtrText>
                    <Amount amount={row.amount} currency={row.currency_label} />
                    <StatusBadge status={row.status} label={row.status_label} />
                </li>
            ))}
        </ul>
    );
}

type Props = {
    previous: AlertRow[];
    pending: AlertRow[];
    martyr: Martyr | null;
};

function MartyrWarning({ martyr }: { martyr: Martyr }) {
    return (
        <AppAlert tone="warning" title="صاحب هذا الملف مسجل شهيداً">
            <p>
                تاريخ الاستشهاد:{' '}
                {martyr.date ? <LtrText>{martyr.date}</LtrText> : 'غير مسجل'}.
                قد تكون المساعدة للأسرة.
            </p>
        </AppAlert>
    );
}

/** Warns about a martyr, earlier letters and studies still waiting; it never blocks the save (FR-CS-02). */
export function CreateAlerts({ previous, pending, martyr }: Props) {
    if (previous.length === 0 && pending.length === 0 && !martyr) {
        return null;
    }

    return (
        <div className="grid gap-3">
            {martyr && <MartyrWarning martyr={martyr} />}
            {pending.length > 0 && (
                <AppAlert tone="warning" title="لهذا الشخص دراسة قيد الانتظار">
                    <Rows rows={pending} />
                </AppAlert>
            )}
            {previous.length > 0 && (
                <AppAlert tone="info" title="الكتب السابقة لهذا الشخص">
                    <Rows rows={previous} />
                </AppAlert>
            )}
        </div>
    );
}
