import { Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, UserPlus } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import type { Preview, Ref } from '@/lib/saved-lists';
import { KpiTile } from '@/pages/reports/persons/quality-parts';
import { show } from '@/routes/saved-lists';

type Props = {
    preview: Preview;
    /** Grows with every answer: each one moves the focus back here. */
    version: number;
};

type Line = { row: number; text: ReactNode };

/** A folded list of rows of the file, each with its Excel row number. */
function Lines({
    title,
    lines,
    total,
}: {
    title: string;
    lines: Line[];
    total: number;
}) {
    if (total === 0) {
        return null;
    }

    return (
        <details className="rounded-lg border px-4">
            <summary className="flex min-h-11 cursor-pointer items-center text-sm font-medium">
                {title}
            </summary>
            <ul className="space-y-1 pb-3 text-sm">
                {lines.map((line) => (
                    <li key={line.row} className="break-words">
                        السطر <LtrText>{line.row}</LtrText>: {line.text}
                    </li>
                ))}
            </ul>
            {total > lines.length && (
                <p className="pb-3 text-sm text-muted-foreground">
                    تظهر أول {formatNumber(lines.length)} فقط.
                </p>
            )}
        </details>
    );
}

function Groups({ preview }: { preview: Preview }) {
    const { summary, samples } = preview;

    return (
        <div className="grid items-start gap-3 lg:grid-cols-3">
            <div className="space-y-2">
                <KpiTile
                    label="موجود في الهيكل"
                    value={summary.linked}
                    tone="good"
                    icon={CheckCircle2}
                />
                <Lines
                    title="أول الأسماء الموجودة"
                    total={summary.linked}
                    lines={samples.linked.map((item) => ({
                        row: item.row,
                        text: `${item.name ?? '—'}، في الهيكل: ${item.person}`,
                    }))}
                />
            </div>
            <div className="space-y-2">
                <KpiTile
                    label="سيضاف إلى الهيكل"
                    value={summary.added}
                    tone="neutral"
                    icon={UserPlus}
                />
                <Lines
                    title="أول الأسماء الجديدة"
                    total={summary.added}
                    lines={samples.added.map((item) => ({
                        row: item.row,
                        text: (
                            <>
                                {item.name}
                                {item.national_id && (
                                    <>
                                        ، <LtrText>{item.national_id}</LtrText>
                                    </>
                                )}
                            </>
                        ),
                    }))}
                />
            </div>
            <div className="space-y-2">
                <KpiTile
                    label="يحتاج تأكيداً"
                    value={summary.waiting}
                    tone="warning"
                    icon={AlertTriangle}
                />
                <Lines
                    title="أول الأسماء المعلقة"
                    total={summary.waiting}
                    lines={samples.waiting.map((item) => ({
                        row: item.row,
                        text: `${item.name ?? '—'}: ${item.reason}`,
                    }))}
                />
            </div>
        </div>
    );
}

function AlreadySaved({ list }: { list: Ref }) {
    return (
        <AppAlert tone="error">
            هذه الورقة محفوظة في كشف «{list.name}».{' '}
            <Link
                href={show.url(list.id)}
                className="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
            >
                افتح الكشف
            </Link>
        </AppAlert>
    );
}

/** What the file has that will not be saved as written, so that nothing disappears silently. */
function Unread({ preview }: { preview: Preview }) {
    const { summary, ignored, unread } = preview;

    return (
        <>
            <Lines
                title={`أسطر لم تُقرأ (${formatNumber(summary.ignored)})`}
                total={summary.ignored}
                lines={ignored.map((item) => ({
                    row: item.row,
                    text: item.text,
                }))}
            />
            <Lines
                title={`تواريخ لم تُقرأ (${formatNumber(summary.unread_dates)})`}
                total={summary.unread_dates}
                lines={unread.map((item) => ({
                    row: item.row,
                    text: `${item.name ?? '—'}، المكتوب: ${item.text}`,
                }))}
            />
            {summary.cut > 0 && (
                <p className="text-sm text-muted-foreground">
                    قُص نص طويل في {formatNumber(summary.cut)} من الأسطر.
                </p>
            )}
        </>
    );
}

export function PreviewSummary({ preview, version }: Props) {
    const heading = useRef<HTMLHeadingElement>(null);
    const { summary, saved_in: savedIn } = preview;

    useEffect(() => {
        heading.current?.focus();
    }, [version]);

    return (
        <section aria-labelledby="list-preview" className="space-y-3">
            <h2
                id="list-preview"
                ref={heading}
                tabIndex={-1}
                className="text-base font-bold"
            >
                نتيجة الفحص
            </h2>
            {savedIn && <AlreadySaved list={savedIn} />}
            <p className="text-sm">
                عدد الأسماء في الملف: {formatNumber(summary.rows)}. لم يُحفظ شيء
                بعد.
            </p>
            <Groups preview={preview} />
            {summary.rows === 0 && (
                <AppAlert tone="error">لا يوجد في الملف أي اسم</AppAlert>
            )}
            {summary.rows > 0 && summary.added === 0 && (
                <AppAlert tone="info">
                    لا يوجد اسم جديد ليضاف إلى الهيكل. سيُحفظ الكشف فقط.
                </AppAlert>
            )}
            {summary.waiting > 0 && (
                <AppAlert tone="warning">
                    يمكن تأكيد الأسماء المعلقة بعد الحفظ
                </AppAlert>
            )}
            <Unread preview={preview} />
        </section>
    );
}
