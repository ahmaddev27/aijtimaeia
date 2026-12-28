import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import type {
    StructureCandidate,
    StructureField,
    StructureRow,
    StructureStatus,
} from '@/lib/structure-check';
import { show as personShow } from '@/routes/persons';

const STATUS_VARIANT: Record<
    StructureStatus,
    'success' | 'neutral' | 'warning' | 'danger'
> = {
    ok: 'success',
    differs: 'warning',
    missing: 'danger',
    choose: 'neutral',
};

/** Fields whose values are numbers and so are kept left to right. */
const LTR_FIELDS = new Set([
    'national_id',
    'phone_primary',
    'phone_secondary',
]);

/** A new tab: leaving this page would lose the result, which lives in its state only. */
function PersonLink({ id, label }: { id: number; label: string }) {
    return (
        <a
            href={personShow.url(id)}
            target="_blank"
            rel="noreferrer"
            className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
        >
            {label}
            <span className="sr-only"> (يفتح في تبويب جديد)</span>
        </a>
    );
}

function Value({ field, value }: { field: string; value: string | null }) {
    if (value === null) {
        return '—';
    }

    return LTR_FIELDS.has(field) ? <LtrText>{value}</LtrText> : value;
}

export function StatusCell({ row }: { row: StructureRow }) {
    return (
        <div className="space-y-1">
            <Badge variant={STATUS_VARIANT[row.status.value]}>
                {row.status.label}
            </Badge>
            {row.reason && (
                <p className="text-xs text-muted-foreground">{row.reason}</p>
            )}
            {row.repeated_count > 0 && (
                <p className="text-xs font-medium">
                    مكرر مع السطر <LtrText>{row.repeated.join('، ')}</LtrText>
                    {row.repeated_count > row.repeated.length && ' وغيرها'}
                </p>
            )}
        </div>
    );
}

export function NameCell({ row }: { row: StructureRow }) {
    const { person, registry_name: registry } = row;

    return (
        <div className="break-words">
            <p className="font-medium">{row.name ?? '—'}</p>
            <p className="text-xs text-muted-foreground">
                الاسم: {row.name_check.label}
            </p>
            {registry !== null && (
                <p className="text-xs text-muted-foreground">
                    في الهيكل:{' '}
                    {person ? (
                        <PersonLink id={person.id} label={registry} />
                    ) : (
                        registry
                    )}
                </p>
            )}
        </div>
    );
}

export function IdCell({ row }: { row: StructureRow }) {
    const recorded = row.person?.national_id ?? null;

    return (
        <div className="break-all">
            {row.national_id ? <LtrText>{row.national_id}</LtrText> : '—'}
            <p className="text-xs break-normal text-muted-foreground">
                {row.id_check.label}
            </p>
            {recorded !== null && recorded !== row.national_id && (
                <p className="text-xs text-muted-foreground">
                    في الهيكل: <LtrText>{recorded}</LtrText>
                </p>
            )}
        </div>
    );
}

function DifferingField({ item }: { item: StructureField }) {
    return (
        <li className="rounded-md bg-muted/60 p-2">
            <p className="font-medium">
                {item.label}: {item.state_label}
            </p>
            <p className="text-xs break-words">
                في الملف: <Value field={item.field} value={item.file} />
            </p>
            <p className="text-xs break-words">
                في الهيكل: <Value field={item.field} value={item.registry} />
            </p>
        </li>
    );
}

/** A value that was not compared is shown as the file wrote it. */
function PlainField({ item }: { item: StructureField }) {
    return (
        <li className="text-xs break-words text-muted-foreground">
            {item.label}: <Value field={item.field} value={item.file} /> (
            {item.state_label})
        </li>
    );
}

export function DataCell({ row }: { row: StructureRow }) {
    if (row.fields.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    const differs = (item: StructureField) =>
        item.state === 'differs' || item.state === 'registry_empty';

    return (
        <ul className="space-y-1 text-sm">
            {row.fields.filter(differs).map((item) => (
                <DifferingField key={item.field} item={item} />
            ))}
            {row.fields
                .filter((item) => !differs(item))
                .map((item) => (
                    <PlainField key={item.field} item={item} />
                ))}
        </ul>
    );
}

function Candidate({ item }: { item: StructureCandidate }) {
    return (
        <li className="break-words">
            <PersonLink id={item.person_id} label={item.name} />
            <span className="text-xs text-muted-foreground">
                {item.national_id && (
                    <>
                        {' '}
                        <LtrText>{item.national_id}</LtrText>
                    </>
                )}
                {item.governorate && ` · ${item.governorate}`}
                {item.relation && ` · ${item.relation}`}
                {item.holds_id && ' · صاحب رقم الهوية'}
                {item.deleted && ' · محذوف'}
            </span>
        </li>
    );
}

/** Who the row may mean; this page only tells, the choice is made where lists are saved. */
export function Candidates({ row }: { row: StructureRow }) {
    if (row.candidates.length + row.outside.length === 0) {
        return null;
    }

    return (
        <details className="text-sm">
            <summary className="flex min-h-11 cursor-pointer items-center text-primary">
                الأسماء المحتملة، السطر {row.row}
            </summary>
            <ul className="space-y-1">
                {row.candidates.map((item) => (
                    <Candidate key={item.person_id} item={item} />
                ))}
                {row.outside.map((item, at) => (
                    <li key={at} className="break-words">
                        {item.name ?? '—'} (خارج الهيكل)
                    </li>
                ))}
            </ul>
            {row.more > 0 && (
                <p className="text-xs text-muted-foreground">
                    وغيرهم <LtrText>{row.more}</LtrText>
                </p>
            )}
        </details>
    );
}
