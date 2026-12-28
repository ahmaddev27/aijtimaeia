import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    UserPlus,
    UserSearch,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import { STATUS_LABELS } from '@/lib/saved-lists';
import type { Preview, Ref, RowStatus } from '@/lib/saved-lists';
import { cn } from '@/lib/utils';
import { KpiTile } from '@/pages/reports/persons/quality-parts';
import { show } from '@/routes/saved-lists';
import { FileNumber } from './file-value';

type Props = {
    preview: Preview;
    /** Grows with every answer: each one moves the focus back here. */
    version: number;
};

type Line = { row: number; text: ReactNode };

/** The letter of the first other column headed like the name column: it may hold names that were not read. */
function secondNameColumn({ list, chosen }: Preview['columns']): string | null {
    const name = list.find((column) => column.index === chosen.name);
    const heading = name?.header?.trim();

    if (!heading) {
        return null;
    }

    const twin = list.find(
        (column) =>
            column.index !== chosen.name && column.header?.trim() === heading,
    );

    return twin?.letter ?? null;
}

/** A folded list of rows of the file, each with its Excel row number. */
function Lines({
    title,
    lines,
    total,
    className,
}: {
    title: string;
    lines: Line[];
    total: number;
    className?: string;
}) {
    if (total === 0) {
        return null;
    }

    return (
        <details className={cn('rounded-lg border px-4', className)}>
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

type Group = {
    status: RowStatus;
    title: string;
    tone: 'good' | 'neutral' | 'warning';
    icon: typeof UserPlus;
    lines: Line[];
};

const nameOf = (name: string | null) => name ?? '—';

function groups({ samples }: Preview): Group[] {
    return [
        {
            status: 'ok',
            title: 'أول الأسماء الموجودة',
            tone: 'good',
            icon: CheckCircle2,
            lines: samples.ok.map((item) => ({
                row: item.row,
                text: `${nameOf(item.name)}، في الهيكل: ${item.person}`,
            })),
        },
        {
            status: 'differs',
            title: 'أول الأسماء المختلفة',
            tone: 'warning',
            icon: AlertTriangle,
            lines: samples.differs.map((item) => ({
                row: item.row,
                text: `${nameOf(item.name)}، يختلف: ${item.fields.join('، ')}`,
            })),
        },
        {
            status: 'missing',
            title: 'أول الأسماء غير الموجودة',
            tone: 'neutral',
            icon: UserPlus,
            lines: samples.missing.map((item) => ({
                row: item.row,
                text: (
                    <>
                        {nameOf(item.name)}
                        {item.national_id && (
                            <>
                                ، <LtrText>{item.national_id}</LtrText>
                            </>
                        )}
                    </>
                ),
            })),
        },
        {
            status: 'choose',
            title: 'أول الأسماء التي تحتاج اختياراً',
            tone: 'warning',
            icon: UserSearch,
            lines: samples.choose.map((item) => ({
                row: item.row,
                text: `${nameOf(item.name)}: ${item.reason}`,
            })),
        },
    ];
}

/** Below lg the four counts stay together and the folded names follow them, each on a full row. */
function Groups({ preview }: { preview: Preview }) {
    return (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:items-start">
            {groups(preview).map((group) => (
                <div
                    key={group.status}
                    className="contents lg:block lg:min-w-0 lg:space-y-2"
                >
                    <KpiTile
                        compact
                        label={STATUS_LABELS[group.status]}
                        value={preview.summary[group.status]}
                        tone={group.tone}
                        icon={group.icon}
                    />
                    <Lines
                        title={group.title}
                        total={preview.summary[group.status]}
                        lines={group.lines}
                        className="order-1 col-span-2"
                    />
                </div>
            ))}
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
                    text: <FileNumber value={item.text} />,
                }))}
            />
            <Lines
                title={`تواريخ لم تُقرأ (${formatNumber(summary.unread_dates)})`}
                total={summary.unread_dates}
                lines={unread.map((item) => ({
                    row: item.row,
                    text: (
                        <>
                            {item.name ?? '—'}، المكتوب:{' '}
                            <FileNumber value={item.text} />
                        </>
                    ),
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
    const unreadNames = secondNameColumn(preview.columns);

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
                عدد الأسماء في الملف: {formatNumber(summary.rows)}.
                {savedIn === null && ' لم يُحفظ شيء بعد.'}
            </p>
            <Groups preview={preview} />
            {summary.rows === 0 && (
                <AppAlert tone="error">لا يوجد في الملف أي اسم</AppAlert>
            )}
            {savedIn === null && summary.rows > 0 && unreadNames !== null && (
                <AppAlert tone="warning">
                    {`العمود ${unreadNames} عنوانه مثل عنوان عمود الاسم ولم يُقرأ. إن كانت فيه أسماء أخرى من الكشف، فانقلها في الملف تحت الأسماء الأولى ثم افحصه من جديد.`}
                </AppAlert>
            )}
            {savedIn === null && summary.rows > summary.ok && (
                <p className="text-sm text-muted-foreground">
                    الحفظ لا يغير شيئاً في الهيكل، وتعالج الباقي من صفحة الكشف
                    بعد الحفظ.
                </p>
            )}
            <Unread preview={preview} />
        </section>
    );
}
