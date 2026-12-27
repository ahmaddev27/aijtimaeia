import { GitCompareArrows, Link2, Link2Off, UserSearch } from 'lucide-react';
import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { STATUS_LABELS } from '@/lib/saved-lists';
import type { ListRow, RowStatus } from '@/lib/saved-lists';
import { show as personShow } from '@/routes/persons';
import { RowValues } from './file-value';
import type { SettleMode } from './settle-dialog';

export type RowActions = {
    onSettle: (row: ListRow, mode: SettleMode) => void;
    onDifferences: (row: ListRow) => void;
    onUnlink: (row: ListRow) => void;
    onEdit: (row: ListRow) => void;
    onRemove: (row: ListRow) => void;
};

type Props = RowActions & {
    rows: ListRow[];
    canManage: boolean;
    disabled: boolean;
};

type ItemProps = Omit<Props, 'rows'> & { row: ListRow };

const STATUS_VARIANTS = {
    ok: 'success',
    differs: 'warning',
    missing: 'danger',
    choose: 'warning',
} as const satisfies Record<RowStatus, string>;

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

/** What settles a row in the state it is in. */
function SettleActions(props: ItemProps) {
    const { row, disabled, onSettle } = props;
    const shared = { row, disabled };

    if (row.status === 'differs') {
        return (
            <ActionButton
                {...shared}
                label="مراجعة الاختلاف"
                icon={GitCompareArrows}
                variant="default"
                onClick={props.onDifferences}
            />
        );
    }

    if (row.status === 'missing') {
        return (
            <>
                <ActionButton
                    {...shared}
                    label="إضافة إلى الهيكل"
                    icon={actionIcons.addPerson}
                    variant="default"
                    onClick={() => onSettle(row, 'add')}
                />
                <ActionButton
                    {...shared}
                    label="ربط بشخص موجود"
                    icon={Link2}
                    onClick={() => onSettle(row, 'link')}
                />
            </>
        );
    }

    return row.status === 'choose' ? (
        <ActionButton
            {...shared}
            label="اختيار صاحب الاسم"
            icon={UserSearch}
            variant="default"
            onClick={() => onSettle(row, 'choose')}
        />
    ) : null;
}

function Actions(props: ItemProps) {
    const { row, disabled } = props;
    const shared = { row, disabled };

    return (
        <div className="flex flex-wrap gap-2">
            <SettleActions {...props} />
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
                label="تعديل بيانات السطر"
                icon={actionIcons.edit}
                onClick={props.onEdit}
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

function Badges({ row }: { row: ListRow }) {
    return (
        <div className="flex flex-wrap gap-2">
            {row.cut.length > 0 && <Badge variant="neutral">قُص النص</Badge>}
            <Badge variant={STATUS_VARIANTS[row.status]}>
                {STATUS_LABELS[row.status]}
            </Badge>
        </div>
    );
}

/** Why a row waits, or which of its fields differ. */
function Notes({ row }: { row: ListRow }) {
    if (row.status === 'choose' && row.wait) {
        return <p className="text-sm break-words">{row.wait.label}</p>;
    }

    return row.diff.length > 0 ? (
        <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className="text-muted-foreground">يختلف:</span>
            {row.diff.map((item) => (
                <Badge key={item.field} variant="warning">
                    {item.label}
                </Badge>
            ))}
        </div>
    ) : null;
}

function RowCard(props: ItemProps) {
    const { row, canManage } = props;

    return (
        <li className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground shadow">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="text-xs text-muted-foreground">
                        الاسم في الملف، السطر <LtrText>{row.row_number}</LtrText>
                    </p>
                    <p className="font-medium break-words">{row.name ?? '—'}</p>
                </div>
                <Badges row={row} />
            </div>
            <Notes row={row} />
            <RowValues row={row} className="md:grid-cols-5" />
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
