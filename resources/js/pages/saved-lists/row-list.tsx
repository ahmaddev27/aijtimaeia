import { CalendarDays, Link2Off, UserSearch } from 'lucide-react';
import type { ReactNode } from 'react';
import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import type { ListRow } from '@/lib/saved-lists';
import { show as personShow } from '@/routes/persons';
import { FileNumber } from './file-value';

export type RowActions = {
    onSettle: (row: ListRow) => void;
    onUnlink: (row: ListRow) => void;
    onDate: (row: ListRow) => void;
    onRemove: (row: ListRow) => void;
};

type Props = RowActions & {
    rows: ListRow[];
    dateLabel: string;
    canManage: boolean;
    disabled: boolean;
};

type ItemProps = Omit<Props, 'rows'> & { row: ListRow };

function Value({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

function EventDate({ row }: { row: ListRow }) {
    if (row.event_date_label) {
        return <LtrText>{row.event_date_label}</LtrText>;
    }

    return row.event_date_text ? (
        <>{row.event_date_text} (لم يُقرأ)</>
    ) : (
        <>—</>
    );
}

function FileValues({ row, dateLabel }: { row: ListRow; dateLabel: string }) {
    return (
        <dl className="grid grid-cols-2 gap-2 text-sm md:grid-cols-5">
            <Value label="الهوية">
                <FileNumber value={row.national_id_text} />
            </Value>
            <Value label="الجوال">
                <FileNumber value={row.phone_text} />
            </Value>
            <Value label={dateLabel}>
                <EventDate row={row} />
            </Value>
            <Value label="المهمة">{row.task_text ?? '—'}</Value>
            <Value label="المحافظة">{row.governorate_text ?? '—'}</Value>
        </dl>
    );
}

/** A deleted record has no page to open. */
function LinkedPerson({ row }: { row: ListRow }) {
    const { person, link } = row;

    if (!person) {
        return null;
    }

    return (
        <p className="flex flex-wrap items-center gap-x-2 text-sm">
            <span className="text-muted-foreground">في الهيكل:</span>
            {person.deleted ? (
                <>
                    <span className="font-medium">{person.name}</span>
                    <Badge variant="danger">محذوف من الهيكل</Badge>
                </>
            ) : (
                <a
                    href={personShow.url(person.id)}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex min-h-11 items-center font-medium text-primary underline-offset-4 hover:underline"
                >
                    {person.name}
                    <span className="sr-only"> (يفتح في تبويب جديد)</span>
                </a>
            )}
            {person.national_id && <LtrText>{person.national_id}</LtrText>}
            {link && (
                <span className="text-muted-foreground">({link.label})</span>
            )}
        </p>
    );
}

function Aid({ aid }: { aid: ListRow['aid'] }) {
    if (!aid) {
        return null;
    }

    return (
        <p className="text-sm">
            <span className="text-muted-foreground">
                المساعدات المسجلة باسمه:{' '}
            </span>
            {aid.count > 0 && (
                <>
                    <LtrText>{formatNumber(aid.count)}</LtrText>
                    {aid.last_date && (
                        <>
                            ، آخرها <LtrText>{aid.last_date}</LtrText>
                        </>
                    )}
                </>
            )}
            {aid.count === 0 && !aid.hidden && 'لا توجد'}
            {aid.hidden && (
                <span className="block">
                    توجد سجلات لا تملك صلاحية رؤيتها
                </span>
            )}
        </p>
    );
}

function ActionButton({
    row,
    label,
    icon,
    disabled,
    onClick,
    variant = 'outline',
}: {
    row: ListRow;
    label: string;
    icon: typeof UserSearch;
    disabled: boolean;
    onClick: (row: ListRow) => void;
    variant?: 'default' | 'outline' | 'soft-destructive';
}) {
    return (
        <Button
            type="button"
            variant={variant}
            className="min-h-11"
            icon={icon}
            disabled={disabled}
            aria-label={`${label}، السطر ${row.row_number}`}
            onClick={() => onClick(row)}
        >
            {label}
        </Button>
    );
}

function Actions(props: ItemProps) {
    const { row, disabled } = props;
    const shared = { row, disabled };

    return (
        <div className="flex flex-wrap gap-2">
            {row.wait && (
                <ActionButton
                    {...shared}
                    label="تأكيد"
                    icon={UserSearch}
                    variant="default"
                    onClick={props.onSettle}
                />
            )}
            {row.person && (
                <ActionButton
                    {...shared}
                    label="فك الربط"
                    icon={Link2Off}
                    onClick={props.onUnlink}
                />
            )}
            <ActionButton
                {...shared}
                label="تعديل التاريخ"
                icon={CalendarDays}
                onClick={props.onDate}
            />
            <ActionButton
                {...shared}
                label="حذف من الكشف"
                icon={actionIcons.delete}
                variant="soft-destructive"
                onClick={props.onRemove}
            />
        </div>
    );
}

function RowCard(props: ItemProps) {
    const { row, dateLabel, canManage } = props;

    return (
        <li className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground shadow">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="text-xs text-muted-foreground">
                        الاسم في الملف، السطر <LtrText>{row.row_number}</LtrText>
                    </p>
                    <p className="font-medium break-words">{row.name ?? '—'}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {row.cut.length > 0 && (
                        <Badge variant="neutral">قُص النص</Badge>
                    )}
                    {row.wait && (
                        <Badge
                            variant="warning"
                            className="h-auto whitespace-normal"
                        >
                            {row.wait.label}
                        </Badge>
                    )}
                </div>
            </div>
            <FileValues row={row} dateLabel={dateLabel} />
            <LinkedPerson row={row} />
            <Aid aid={row.aid} />
            {canManage && <Actions {...props} />}
        </li>
    );
}

/** One card per row at every width: a row has too many values for a table that fits a screen. */
export function RowList({ rows, ...props }: Props) {
    return (
        <ul className="space-y-3">
            {rows.map((row) => (
                <RowCard key={row.id} {...props} row={row} />
            ))}
        </ul>
    );
}
