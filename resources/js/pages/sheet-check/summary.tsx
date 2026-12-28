import {
    AlertTriangle,
    CheckCircle2,
    CircleMinus,
    SearchX,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import type { IgnoredRow, SheetSummary } from '@/lib/sheet-check';
import { KpiTile, ReportNote } from '@/pages/reports/persons/quality-parts';

type Props = {
    summary: SheetSummary;
    ignored: IgnoredRow[];
    /** Grows with every answer: each one moves the focus back here. */
    version: number;
};

function Tiles({ summary }: { summary: SheetSummary }) {
    return (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <KpiTile
                compact
                label="استلم"
                value={summary.received}
                tone="good"
                icon={CheckCircle2}
            />
            <KpiTile
                compact
                label="لم يستلم"
                value={summary.not_received}
                tone="neutral"
                icon={CircleMinus}
            />
            <KpiTile
                compact
                label="يحتاج تأكيد"
                value={summary.review}
                tone="warning"
                icon={AlertTriangle}
            />
            <KpiTile
                compact
                label="غير موجود"
                value={summary.not_found}
                tone="danger"
                icon={SearchX}
            />
        </div>
    );
}

/** What the parser did not count as a person, so that nobody disappears silently. */
export function Ignored({
    rows,
    total,
}: {
    rows: IgnoredRow[];
    total: number;
}) {
    if (total === 0) {
        return null;
    }

    return (
        <details className="rounded-lg border px-4">
            <summary className="flex min-h-11 cursor-pointer items-center text-sm text-muted-foreground">
                أسطر لم نحسبها مع الأسماء (مجموع أو توقيع أو عنوان):{' '}
                {formatNumber(total)}
            </summary>
            <ul className="space-y-1 pb-3 text-sm">
                {rows.map((item) => (
                    <li key={item.row} className="break-words">
                        السطر <LtrText>{item.row}</LtrText>: {item.text}
                    </li>
                ))}
            </ul>
            {total > rows.length && (
                <p className="pb-3 text-sm text-muted-foreground">
                    تظهر أول {formatNumber(rows.length)} فقط.
                </p>
            )}
        </details>
    );
}

export function Summary({ summary, ignored, version }: Props) {
    const heading = useRef<HTMLHeadingElement>(null);
    const differs = summary.amount_differs > 0 || summary.date_differs > 0;

    useEffect(() => {
        heading.current?.focus();
    }, [version]);

    return (
        <section aria-labelledby="sheet-summary" className="space-y-3">
            <h2
                id="sheet-summary"
                ref={heading}
                tabIndex={-1}
                className="text-base font-bold"
            >
                نتيجة الفحص
            </h2>
            <Tiles summary={summary} />
            <p className="text-sm">
                عدد الأسماء في الملف: {formatNumber(summary.rows)}
                {summary.duplicates > 0 &&
                    `، منها ${formatNumber(summary.duplicates)} مكرر`}
                .
            </p>
            {differs && (
                <p className="text-sm text-muted-foreground">
                    المبلغ مختلف: {formatNumber(summary.amount_differs)}،
                    التاريخ مختلف: {formatNumber(summary.date_differs)}.
                </p>
            )}
            <Ignored rows={ignored} total={summary.ignored} />
            {summary.review > 0 && (
                <AppAlert tone="warning">
                    عدد الأسماء التي تحتاج تأكيداً:{' '}
                    {formatNumber(summary.review)}. ستظهر في ملف التنزيل في ورقة
                    ثالثة اسمها «يحتاج تأكيد».
                </AppAlert>
            )}
            <ReportNote>
                الفحص يعرف فقط ما هو مسجل في النظام وقت الفحص، ولا نحتفظ
                بالملف.
            </ReportNote>
        </section>
    );
}
