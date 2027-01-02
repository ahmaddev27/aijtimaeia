import { LtrText } from '@/components/ltr-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { CloseNamesStatus } from '@/hooks/use-close-names';
import { actionIcons } from '@/lib/action-icons';
import type { NamedItem } from '@/lib/case-study';
import type { CloseName } from '@/lib/close-names';
import { nameOfItem } from '@/lib/close-names';

type Props = {
    status: CloseNamesStatus;
    rows: CloseName[];
    error: string | null;
    governorates: NamedItem[];
    /** The id being fetched after «اختيار». */
    choosing: number | null;
    onChoose: (row: CloseName) => void;
    /** For a page where the typed name cannot be saved as a new one. */
    texts?: Texts;
};

type Texts = { empty: string; found: string };

const CREATE_TEXTS: Texts = {
    empty: 'لا يوجد اسم قريب. تابع الإدخال كاسم جديد.',
    found: 'إن كان أحدها هو المطلوب فاختره، وإلا تابع كاسم جديد.',
};

function statusText(
    status: CloseNamesStatus,
    found: number,
    error: string | null,
    texts: Texts,
): string {
    if (status === 'idle') {
        return 'اكتب الاسم الأول والثاني على الأقل لعرض الأسماء القريبة.';
    }

    if (status === 'loading') {
        return 'جارٍ البحث…';
    }

    if (error) {
        return error;
    }

    return found === 0 ? texts.empty : texts.found;
}

function Row({
    row,
    governorate,
    choosing,
    stale,
    onChoose,
}: {
    row: CloseName;
    governorate: string;
    choosing: number | null;
    /** The row answers an earlier text than the one in the name field. */
    stale: boolean;
    onChoose: (row: CloseName) => void;
}) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
            <div className="grid min-w-0 gap-1 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium break-words">
                        {row.full_name}
                    </span>
                    <Badge variant="neutral">{row.relation_label}</Badge>
                </div>
                <div className="flex flex-wrap gap-x-3 text-muted-foreground">
                    <span>
                        الهوية: <LtrText>{row.national_id || '—'}</LtrText>
                    </span>
                    <span>
                        الجوال: <LtrText>{row.phone_primary || '—'}</LtrText>
                    </span>
                    {governorate && <span>{governorate}</span>}
                </div>
            </div>
            <Button
                type="button"
                variant="secondary"
                className="min-h-11"
                icon={actionIcons.confirm}
                aria-label={`اختيار ${row.full_name}`}
                loading={choosing === row.id}
                disabled={stale || choosing !== null}
                onClick={() => onChoose(row)}
            >
                اختيار
            </Button>
        </li>
    );
}

/** The registry names close to the one being typed, so a stored person is not added a second time. */
export function CloseNamesPanel({
    status,
    rows,
    error,
    governorates,
    choosing,
    onChoose,
    texts = CREATE_TEXTS,
}: Props) {
    return (
        <section
            aria-label="أسماء قريبة في الهيكل"
            className="grid min-h-40 content-start gap-3 rounded-lg border bg-card p-4 text-card-foreground shadow"
        >
            <h2 className="font-bold">أسماء قريبة في الهيكل</h2>
            <p aria-live="polite" className="text-sm text-muted-foreground">
                {statusText(status, rows.length, error, texts)}
            </p>
            {rows.length > 0 && (
                <ul className="grid max-h-96 gap-2 overflow-y-auto">
                    {rows.map((row) => (
                        <Row
                            key={row.id}
                            row={row}
                            governorate={
                                row.governorate ??
                                nameOfItem(governorates, row.governorate_id)
                            }
                            choosing={choosing}
                            stale={status !== 'done'}
                            onChoose={onChoose}
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}
