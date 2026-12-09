import { Head, router } from '@inertiajs/react';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { CURRENCY_LABELS, formatNumber } from '@/lib/format';
import type { Currency } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/budgets';
import { show as showFund } from '@/routes/budgets/funds';
import { show as showGovernorate } from '@/routes/budgets/governorates';
import type { BreadcrumbItem } from '@/types';
import { EntryForm } from './entry-form';
import type {
    BudgetAmounts,
    BudgetEntry,
    BudgetLine,
    LineFigures,
} from './types';

type Props = {
    line: BudgetLine;
    month: { year: number; month: number; name: string };
    figures: LineFigures[];
    entries: {
        data: BudgetEntry[];
        meta: { current_page: number; last_page: number; total: number };
    };
    canManage: boolean;
};

const FIGURES: { key: keyof BudgetAmounts; title: string }[] = [
    { key: 'spent', title: 'المبلغ المصروف' },
    { key: 'monthly', title: 'المبلغ الشهري' },
    { key: 'carried', title: 'مبلغ مرحّل' },
    { key: 'available', title: 'المبلغ المتوفر' },
    { key: 'extra', title: 'رصيد إضافي' },
    { key: 'remaining', title: 'المبلغ المتبقي' },
];

const CURRENCIES = (Object.keys(CURRENCY_LABELS) as Currency[]).map(
    (value) => ({ value, label: CURRENCY_LABELS[value] }),
);

const lineUrl = (line: BudgetLine) =>
    line.kind === 'fund'
        ? showFund.url({ fund: line.id })
        : showGovernorate.url({ governorate: line.id });

const amountClass = (entry: BudgetEntry) =>
    cn(entry.is_correction && 'text-destructive');

/** An amount with its own currency; two currencies are never added into one figure. */
function Money({ amount, label }: { amount: string; label: string }) {
    return (
        <span className="inline-flex items-baseline gap-1 whitespace-nowrap">
            <LtrText>{formatNumber(Number(amount), 2)}</LtrText>
            <span className="text-xs text-muted-foreground">{label}</span>
        </span>
    );
}

function FigureCards({ figures }: { figures: LineFigures[] }) {
    return (
        <section aria-label="أرقام الشهر" className="grid gap-3 md:grid-cols-2">
            {figures.map((figure) => (
                <div key={figure.currency} className="rounded-lg border p-3">
                    <h2 className="mb-2 font-bold">{figure.currency_label}</h2>
                    <dl className="grid gap-1 text-sm">
                        {FIGURES.map(({ key, title }) => (
                            <div
                                key={key}
                                className="flex justify-between gap-2"
                            >
                                <dt className="text-muted-foreground">
                                    {title}
                                </dt>
                                <dd>
                                    <Money
                                        amount={figure[key]}
                                        label={figure.currency_label}
                                    />
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            ))}
        </section>
    );
}

function EntriesTable({ entries }: { entries: BudgetEntry[] }) {
    return (
        <>
            <div className="hidden rounded-lg border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>التاريخ</TableHead>
                            <TableHead>النوع</TableHead>
                            <TableHead>الشهر</TableHead>
                            <TableHead>المبلغ</TableHead>
                            <TableHead>الملاحظة</TableHead>
                            <TableHead>بواسطة</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {entries.map((entry) => (
                            <TableRow key={entry.id}>
                                <TableCell>
                                    <LtrText>{entry.entry_date}</LtrText>
                                </TableCell>
                                <TableCell>{entry.kind_label}</TableCell>
                                <TableCell>{entry.month_label}</TableCell>
                                <TableCell className={amountClass(entry)}>
                                    <Money
                                        amount={entry.amount}
                                        label={entry.currency_label}
                                    />
                                </TableCell>
                                <TableCell>{entry.note ?? '—'}</TableCell>
                                <TableCell>{entry.creator ?? '—'}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ul className="space-y-2 md:hidden">
                {entries.map((entry) => (
                    <li
                        key={entry.id}
                        className="rounded-lg border p-3 text-sm"
                    >
                        <div className="flex justify-between gap-2 font-medium">
                            <span>
                                {entry.kind_label} — {entry.month_label}
                            </span>
                            <span className={amountClass(entry)}>
                                <Money
                                    amount={entry.amount}
                                    label={entry.currency_label}
                                />
                            </span>
                        </div>
                        <div className="text-muted-foreground">
                            <LtrText>{entry.entry_date}</LtrText> —{' '}
                            {entry.creator ?? '—'}
                        </div>
                        {entry.note && <p className="mt-1">{entry.note}</p>}
                    </li>
                ))}
            </ul>
        </>
    );
}

export default function GovernorateBudget({
    line,
    month,
    figures,
    entries,
    canManage,
}: Props) {
    const url = lineUrl(line);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'موازنات المحافظات', href: index() },
        { title: line.name, href: url },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`موازنة ${line.name}`} />
            <PageContainer>
                <PageHeader
                    title={`موازنة ${line.name}`}
                    description={`أرقام شهر ${month.name} ${month.year}. سجل الحركات لا يُعدَّل ولا يُحذف: الخطأ يُصحَّح بحركة عكسية.`}
                />
                {figures.length > 0 && <FigureCards figures={figures} />}
                {canManage && (
                    <EntryForm line={line} currencies={CURRENCIES} />
                )}
                <section aria-label="سجل الحركات" className="space-y-3">
                    <h2 className="text-base font-bold">سجل الحركات</h2>
                    {entries.data.length === 0 ? (
                        <EmptyState title="لا توجد حركات بعد" />
                    ) : (
                        <>
                            <EntriesTable entries={entries.data} />
                            <ListPager
                                noun="الحركات"
                                total={entries.meta.total}
                                page={entries.meta.current_page}
                                lastPage={entries.meta.last_page}
                                onPage={(page) =>
                                    router.get(
                                        url,
                                        { page },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
                            />
                        </>
                    )}
                </section>
            </PageContainer>
        </AppLayout>
    );
}
