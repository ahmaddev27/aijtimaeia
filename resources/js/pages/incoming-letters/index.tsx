import { Head, Link } from '@inertiajs/react';
import { EmptyState } from '@/components/empty-state';
import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
} from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useListVisit } from '@/hooks/use-list-visit';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/incoming-letters';
import type { BreadcrumbItem } from '@/types';
import { LetterStatusBadge } from './letter-status-badge';
import type { IncomingFilters, IncomingLetterRow, Paged } from './types';

type Props = {
    letters: Paged<IncomingLetterRow>;
    filters: IncomingFilters;
    statuses: { value: string; label: string }[];
    governorates: { id: number; name: string }[];
};

type Query = Record<string, string | number | null | undefined>;

const TITLE = 'الكتب الواردة من المحافظات';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

function LetterCard({ row }: { row: IncomingLetterRow }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
                >
                    كتاب <LtrText>{row.number}</LtrText>
                </Link>
                <LetterStatusBadge
                    status={row.status}
                    label={row.status_label}
                />
            </div>
            <span className="text-sm font-medium">{row.governorate}</span>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>
                    عدد الطلبات: <LtrText>{String(row.requests_count)}</LtrText>
                </span>
                <LtrText>{formatDate(row.letter_date)}</LtrText>
            </div>
        </li>
    );
}

function LetterRowView({ row }: { row: IncomingLetterRow }) {
    return (
        <ClickableRow href={show.url(row.id)}>
            <Td>
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
            </Td>
            <Td>{row.governorate}</Td>
            <Td>
                <LtrText>{formatDate(row.letter_date)}</LtrText>
            </Td>
            <Td>
                <LtrText>{String(row.requests_count)}</LtrText>
            </Td>
            <Td>
                <LetterStatusBadge
                    status={row.status}
                    label={row.status_label}
                />
            </Td>
            <Td>
                <LtrText>{formatDate(row.created_at)}</LtrText>
            </Td>
        </ClickableRow>
    );
}

export default function IncomingLettersIndex({
    letters,
    filters,
    statuses,
    governorates,
}: Props) {
    const { go } = useListVisit(index.url());
    const active = countActiveFilters(filters);
    const options = governorates.map((item) => ({
        value: String(item.id),
        label: item.name,
    }));

    const query = (patch: Query = {}) =>
        compact({ ...filters, per_page: letters.per_page, ...patch });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="الكتب التي أرسلتها المحافظات إلى اللجنة مع أسماء أصحاب الطلبات."
                />

                <FilterBar
                    compact
                    activeCount={active}
                    onClear={() => go(compact({ per_page: letters.per_page }))}
                >
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        options={options}
                        onChange={(value) =>
                            go(query({ governorate_id: value, page: null }))
                        }
                    />
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={statuses}
                        onChange={(value) =>
                            go(query({ status: value, page: null }))
                        }
                    />
                    <DateRangeFilter
                        from={filters.date_from ?? ''}
                        to={filters.date_to ?? ''}
                        onChange={({ from, to }) =>
                            go(
                                query({
                                    date_from: from,
                                    date_to: to,
                                    page: null,
                                }),
                            )
                        }
                    />
                </FilterBar>

                {letters.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد كتب مطابقة'
                                : 'لا توجد كتب واردة بعد'
                        }
                        action={
                            active > 0 && (
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.clearFilters}
                                    onClick={() =>
                                        go(
                                            compact({
                                                per_page: letters.per_page,
                                            }),
                                        )
                                    }
                                >
                                    مسح الفلاتر
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th>رقم الكتاب</Th>
                                    <Th>المحافظة</Th>
                                    <Th>تاريخ الكتاب</Th>
                                    <Th>عدد الطلبات</Th>
                                    <Th>الحالة</Th>
                                    <Th>تاريخ الإرسال</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {letters.data.map((row) => (
                                    <LetterRowView key={row.id} row={row} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={letters.data}
                            renderItem={(row) => (
                                <LetterCard key={row.id} row={row} />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="الكتب"
                    total={letters.total}
                    page={letters.page}
                    lastPage={letters.last_page}
                    onPage={(page) => go(query({ page }))}
                />
            </PageContainer>
        </AppLayout>
    );
}
