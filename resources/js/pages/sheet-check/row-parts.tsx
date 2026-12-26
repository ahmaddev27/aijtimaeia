import { Amount } from '@/components/amount';
import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import { CURRENCY_LABELS } from '@/lib/format';
import type { Currency } from '@/lib/format';
import type {
    SheetCheckRow,
    SheetReceipt,
    SheetStatus,
} from '@/lib/sheet-check';
import { show as studyShow } from '@/routes/case-studies';
import { show as externalShow } from '@/routes/external-cases';
import { show as personShow } from '@/routes/persons';

const STATUS_VARIANT: Record<
    SheetStatus,
    'success' | 'neutral' | 'warning' | 'danger'
> = {
    received: 'success',
    not_received: 'neutral',
    review: 'warning',
    not_found: 'danger',
};

const LINK_CLASS =
    'inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline';

const currencyLabel = (currency: Currency | null): string | null =>
    currency ? CURRENCY_LABELS[currency] : null;

/** A new tab: leaving this page would lose the result, which lives in its state only. */
function NewTabLink({ href, label }: { href: string; label: string }) {
    return (
        <a href={href} target="_blank" rel="noreferrer" className={LINK_CLASS}>
            {label}
            <span className="sr-only"> (يفتح في تبويب جديد)</span>
        </a>
    );
}

export function StatusCell({ row }: { row: SheetCheckRow }) {
    return (
        <Badge variant={STATUS_VARIANT[row.status]}>{row.status_label}</Badge>
    );
}

const has = (row: SheetCheckRow, key: string): boolean =>
    row.notes.some((note) => note.key === key);

/** The tied person, when the system writes them otherwise or has a page for them; a deleted one has none. */
function RecordedName({ row }: { row: SheetCheckRow }) {
    const { person } = row;

    if (!person) {
        return null;
    }

    const linked = person.id !== null && !has(row, 'deleted');

    if (!linked && person.name === row.file_name) {
        return null;
    }

    return (
        <p className="text-xs text-muted-foreground">
            في السجل:{' '}
            {linked && person.id !== null ? (
                <NewTabLink
                    href={personShow.url(person.id)}
                    label={person.name}
                />
            ) : (
                person.name
            )}
        </p>
    );
}

/** The name as the file writes it, and the person of the system when one was tied to the row. */
export function NameCell({ row }: { row: SheetCheckRow }) {
    const { person, file_name: fileName } = row;

    return (
        <div className="break-words">
            <p className="font-medium">{fileName ?? person?.name ?? '—'}</p>
            <RecordedName row={row} />
            {person?.governorate && (
                <p className="text-xs text-muted-foreground">
                    {person.governorate}
                </p>
            )}
        </div>
    );
}

export function IdCell({ row }: { row: SheetCheckRow }) {
    const recorded = row.person?.national_id ?? null;
    const shown = row.file_id ?? recorded;

    return (
        <div>
            {shown ? <LtrText>{shown}</LtrText> : '—'}
            {recorded !== null && recorded !== shown && (
                <p className="text-xs text-muted-foreground">
                    في السجل: <LtrText>{recorded}</LtrText>
                </p>
            )}
        </div>
    );
}

/** How many times this person received; a row that waits for a confirmation has no answer. */
export function timesOf(row: SheetCheckRow): string {
    return row.person && row.status !== 'review'
        ? String(row.receipts.length)
        : '—';
}

function receiptHref(receipt: SheetReceipt): string {
    return receipt.type === 'study'
        ? studyShow.url(receipt.id)
        : externalShow.url(receipt.id);
}

/** What the file says, under the receipts, when it does not agree with them. */
function FileValues({ row }: { row: SheetCheckRow }) {
    const amount = has(row, 'amount_differs');
    const date = has(row, 'date_differs');

    if (!amount && !date) {
        return null;
    }

    return (
        <p className="text-xs text-muted-foreground">
            في الملف:{' '}
            {amount && (
                <Amount
                    amount={row.file_amount}
                    currency={currencyLabel(row.file_currency)}
                />
            )}{' '}
            {date && <LtrText>{row.file_date}</LtrText>}
        </p>
    );
}

export function Receipts({ row }: { row: SheetCheckRow }) {
    if (row.receipts.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <div>
            <ul className="space-y-1">
                {row.receipts.map((receipt) => (
                    <li
                        key={`${receipt.type}-${receipt.id}`}
                        className="flex flex-wrap items-center gap-x-2"
                    >
                        <span className="text-xs text-muted-foreground">
                            {receipt.type_label}
                        </span>
                        <NewTabLink
                            href={receiptHref(receipt)}
                            label={receipt.number}
                        />
                        <LtrText>{receipt.date ?? '—'}</LtrText>
                        <Amount
                            amount={receipt.amount}
                            currency={currencyLabel(receipt.currency)}
                        />
                    </li>
                ))}
            </ul>
            <FileValues row={row} />
        </div>
    );
}

/** The reason of a row without a payment first, then its notes. */
export function Notes({ row }: { row: SheetCheckRow }) {
    if (!row.reason_label && row.notes.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <ul className="space-y-1 text-sm break-words">
            {row.reason_label && <li>{row.reason_label}</li>}
            {row.notes.map((note) => (
                <li key={note.key} className="text-muted-foreground">
                    {note.label}
                    {note.detail && `: ${note.detail}`}
                </li>
            ))}
        </ul>
    );
}
