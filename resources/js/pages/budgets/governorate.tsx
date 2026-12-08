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
import { cn } from '@/lib/utils';
import { index } from '@/routes/budgets';
import { show } from '@/routes/budgets/governorates';
import type { BreadcrumbItem } from '@/types';
import { BudgetFigures, Money } from './budget-figures';
import { EntryForm } from './entry-form';
import type { BudgetEntry, BudgetRow } from './types';

type Props = {
    governorate: { id: number; name: string };
    figures: BudgetRow[];
    entries: {
        data: BudgetEntry[];
        meta: { current_page: number; last_page: number; total: number };
    };
    currencies: { value: string; label: string }[];
    canManage: boolean;
};

const kindLabel = (entry: BudgetEntry) =>
    entry.is_correction ? 'تصحيح' : 'تخصيص';

const amountClass = (entry: BudgetEntry) =>
    cn(entry.is_correction && 'text-destructive');

function EntriesTable({ entries }: { entries: BudgetEntry[] }) {
    return (
        <>
            <div className="hidden rounded-lg border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>التاريخ</TableHead>
                            <TableHead>النوع</TableHead>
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
                                <TableCell>{kindLabel(entry)}</TableCell>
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
                            <span>{kindLabel(entry)}</span>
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
    governorate,
    figures,
    entries,
    currencies,
    canManage,
}: Props) {
    const url = show.url({ governorate: governorate.id });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'موازنات المحافظات', href: index() },
        { title: governorate.name, href: url },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`موازنة ${governorate.name}`} />
            <PageContainer>
                <PageHeader
                    title={`موازنة ${governorate.name}`}
                    description="سجل الحركات لا يُعدَّل ولا يُحذف: الخطأ يُصحَّح بحركة عكسية."
                />
                {figures.length > 0 && (
                    <BudgetFigures rows={figures} totals={[]} linked={false} />
                )}
                {canManage && (
                    <EntryForm
                        governorateId={governorate.id}
                        currencies={currencies}
                    />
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
