import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    SearchResultCards,
    SearchResultTable,
} from '@/components/disbursements/search-results';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { CardSkeleton, TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { cleanSearchInput, emptyTitle } from '@/lib/disbursement-search';
import type { SearchResults, SearchRow } from '@/lib/disbursement-search';
import { formatNumber, toWesternDigits } from '@/lib/format';
import { index, pending } from '@/routes/disbursements';
import type { BreadcrumbItem } from '@/types';
import { CaseStudyCard } from './card';
import type { StudyCard } from './card';

type Props = {
    number: string;
    kind: string;
    searched: boolean;
    card: StudyCard | null;
    results: SearchResults | null;
    /** The queue size and today's latest disbursements; null once a search was made. */
    overview: { pending: number; today: SearchRow[] } | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الاعتماد والصرف', href: index() },
];

function Overview({ data }: { data: NonNullable<Props['overview']> }) {
    return (
        <section aria-label="نظرة سريعة" className="grid gap-4">
            <Link
                href={pending()}
                className="flex min-h-11 w-fit items-center gap-2 rounded-md text-primary underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                قيد الانتظار:
                <bdi dir="ltr" className="font-bold tabular-nums">
                    {formatNumber(data.pending)}
                </bdi>
            </Link>
            <h2 className="text-base font-semibold">آخر ما صُرف اليوم</h2>
            {data.today.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    لم يُصرف شيء اليوم بعد.
                </p>
            ) : (
                <>
                    <SearchResultTable rows={data.today} />
                    <SearchResultCards rows={data.today} />
                </>
            )}
        </section>
    );
}

export default function DisbursementSearch({
    number,
    kind,
    searched,
    card,
    results,
    overview,
}: Props) {
    const [value, setValue] = useSyncedState(number);
    const { busy, handlers } = useBusy();

    const go = (page?: number) =>
        router.get(
            index.url({
                query: { number: value.trim(), ...(page ? { page } : {}) },
            }),
            {},
            { preserveState: true, ...handlers },
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        go();
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الاعتماد والصرف" />
            <PageContainer>
                <PageHeader
                    title="الاعتماد والصرف"
                    description="اكتب رقم الصادر («15» للسنة الحالية أو «15/2026»)، أو رقم الهوية (9 أرقام)، أو الاسم بأي ترتيب."
                />
                <form onSubmit={submit} className="flex gap-2">
                    <Input
                        value={value}
                        onChange={(event) =>
                            setValue(
                                cleanSearchInput(
                                    toWesternDigits(event.target.value),
                                ),
                            )
                        }
                        autoComplete="off"
                        inputMode="search"
                        aria-label="بحث"
                        placeholder="رقم الصادر أو الهوية أو الاسم"
                        className="min-h-11"
                        autoFocus
                    />
                    <Button
                        type="submit"
                        className="min-h-11"
                        icon={actionIcons.search}
                        loading={busy}
                    >
                        بحث
                    </Button>
                </form>
                {overview && <Overview data={overview} />}
                {card && <CaseStudyCard card={card} />}
                {busy && results ? (
                    <>
                        <div className="hidden md:block">
                            <TableSkeleton rows={6} columns={6} />
                        </div>
                        <div className="md:hidden">
                            <CardSkeleton count={3} />
                        </div>
                    </>
                ) : (
                    results &&
                    results.data.length > 0 && (
                        <>
                            <SearchResultTable rows={results.data} />
                            <SearchResultCards rows={results.data} />
                        </>
                    )
                )}
                {results && results.data.length > 0 && (
                    <ListPager
                        noun="الدراسات"
                        total={results.total}
                        page={results.current_page}
                        lastPage={results.last_page}
                        onPage={go}
                    />
                )}
                {searched &&
                    !card &&
                    (!results || results.data.length === 0) && (
                        <EmptyState title={emptyTitle(kind)} />
                    )}
            </PageContainer>
        </AppLayout>
    );
}
