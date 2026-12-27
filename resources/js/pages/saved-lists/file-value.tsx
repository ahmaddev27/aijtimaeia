import type { ReactNode } from 'react';
import { LtrText } from '@/components/ltr-text';
import { ROW_FIELDS } from '@/lib/saved-lists';
import type { ListRow } from '@/lib/saved-lists';
import { cn } from '@/lib/utils';

/** An ID, phone or date as the file wrote it: its groups keep their order, and so do words written in its place. */
export function FileNumber({ value }: { value: string | null }) {
    if (!value) {
        return '—';
    }

    return /\p{L}/u.test(value) ? value : <LtrText>{value}</LtrText>;
}

function EventDate({ row }: { row: ListRow }) {
    if (row.event_date_label) {
        return <LtrText>{row.event_date_label}</LtrText>;
    }

    return (
        <>
            <FileNumber value={row.event_date_text} />
            {row.event_date_text && ' (لم يُقرأ)'}
        </>
    );
}

function Value({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

/** Shown even when the file left them empty: they are what tells one name from another. */
const ALWAYS = ['national_id_text', 'phone_text'];

type Props = { row: ListRow; withName?: boolean; className?: string };

/** What the file wrote on a row. */
export function RowValues({ row, withName = false, className }: Props) {
    const fields = ROW_FIELDS.filter(({ key }) =>
        key === 'name' ? withName : ALWAYS.includes(key) || row[key],
    );

    return (
        <dl className={cn('grid grid-cols-2 gap-2 text-sm', className)}>
            {fields.map(({ key, label }) => (
                <Value key={key} label={label}>
                    <FileNumber value={row[key]} />
                </Value>
            ))}
            <Value label="التاريخ">
                <EventDate row={row} />
            </Value>
        </dl>
    );
}
