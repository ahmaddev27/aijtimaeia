import { useEffect, useRef } from 'react';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import type {
    StructureCheckResponse,
    StructureFilter,
} from '@/lib/structure-check';
import { cn } from '@/lib/utils';
import { Ignored } from '@/pages/sheet-check/summary';

type Card = {
    filter: StructureFilter;
    label: string;
    count: number;
    tone?: string;
};

type Props = {
    response: StructureCheckResponse;
    filter: StructureFilter;
    onFilter: (filter: StructureFilter) => void;
    /** Grows with every answer: each one moves the focus back here. */
    version: number;
};

function cardsOf({ summary }: StructureCheckResponse): Card[] {
    return [
        { filter: 'all', label: 'كل الأسطر', count: summary.rows },
        {
            filter: 'ok',
            label: 'مطابق',
            count: summary.ok,
            tone: 'text-emerald-700 dark:text-emerald-400',
        },
        {
            filter: 'differs',
            label: 'فيه اختلاف',
            count: summary.differs,
            tone: 'text-amber-700 dark:text-amber-400',
        },
        {
            filter: 'missing',
            label: 'غير موجود في الهيكل',
            count: summary.missing,
            tone: 'text-red-700 dark:text-red-400',
        },
        { filter: 'choose', label: 'يحتاج اختيار', count: summary.choose },
        { filter: 'repeated', label: 'مكرر في الكشف', count: summary.repeated },
    ];
}

function CountCards({ response, filter, onFilter }: Omit<Props, 'version'>) {
    return (
        <div
            role="group"
            aria-label="تصفية حسب النتيجة"
            className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6"
        >
            {cardsOf(response).map((card) => (
                <button
                    key={card.filter}
                    type="button"
                    aria-pressed={filter === card.filter}
                    onClick={() => onFilter(card.filter)}
                    className={cn(
                        'min-h-11 min-w-0 rounded-lg border bg-card p-3 text-start text-card-foreground shadow transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        filter === card.filter && 'border-primary bg-muted',
                    )}
                >
                    <span className="block text-sm text-muted-foreground">
                        {card.label}
                    </span>
                    <span
                        className={cn(
                            'block text-2xl font-bold tabular-nums',
                            card.tone,
                        )}
                    >
                        <LtrText>{formatNumber(card.count)}</LtrText>
                    </span>
                </button>
            ))}
        </div>
    );
}

function FieldChips({ response, filter, onFilter }: Omit<Props, 'version'>) {
    if (response.field_differences.length === 0) {
        return null;
    }

    return (
        <ul aria-label="الاختلافات حسب الحقل" className="flex flex-wrap gap-2">
            {response.field_differences.map((item) => {
                const key: StructureFilter = `field:${item.field}`;

                return (
                    <li key={item.field}>
                        <button
                            type="button"
                            aria-pressed={filter === key}
                            onClick={() =>
                                onFilter(filter === key ? 'all' : key)
                            }
                            className={cn(
                                'min-h-11 rounded-full border px-4 text-sm hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                filter === key && 'border-primary bg-muted',
                            )}
                        >
                            اختلاف {item.label}:{' '}
                            <LtrText>{formatNumber(item.count)}</LtrText>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

export function Summary({ version, ...props }: Props) {
    const heading = useRef<HTMLHeadingElement>(null);
    const { response } = props;

    useEffect(() => {
        heading.current?.focus();
    }, [version]);

    return (
        <section aria-labelledby="structure-summary" className="space-y-3">
            <h2
                id="structure-summary"
                ref={heading}
                tabIndex={-1}
                className="text-base font-bold"
            >
                نتيجة الفحص
            </h2>
            <CountCards {...props} />
            <FieldChips {...props} />
            <Ignored rows={response.ignored} total={response.summary.ignored} />
            <p className="text-sm text-muted-foreground">
                الفحص للقراءة فقط: لا يغيّر الهيكل ولا يحفظ الملف.
            </p>
        </section>
    );
}
