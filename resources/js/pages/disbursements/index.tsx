import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    SearchResultCards,
    SearchResultTable,
} from '@/components/disbursements/search-results';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import {
    cleanSearchInput,
    emptyTitle,
} from '@/lib/disbursement-search';
import type { SearchResults } from '@/lib/disbursement-search';
import { toWesternDigits } from '@/lib/format';
import { index } from '@/routes/disbursements';
import type { BreadcrumbItem } from '@/types';
import { CaseStudyCard } from './card';
import type { StudyCard } from './card';

type Props = {
    number: string;
    kind: string;
    searched: boolean;
    card: StudyCard | null;
    results: SearchResults | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الاعتماد والصرف', href: index() },
];

export default function DisbursementSearch({
    number,
    kind,
    searched,
    card,
    results,
}: Props) {
    const [value, setValue] = useState(number);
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
            <div className="space-y-4 p-4">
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
                {card && <CaseStudyCard card={card} />}
                {results && results.data.length > 0 && (
                    <>
                        <SearchResultTable rows={results.data} />
                        <SearchResultCards rows={results.data} />
                        <nav
                            aria-label="الترقيم"
                            className="flex flex-wrap items-center justify-between gap-3"
                        >
                            <p className="text-sm text-muted-foreground">
                                عدد الدراسات: {results.total}
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.back}
                                    disabled={results.current_page <= 1}
                                    onClick={() => go(results.current_page - 1)}
                                >
                                    السابق
                                </Button>
                                <span className="text-sm">
                                    {results.current_page} / {results.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.next}
                                    disabled={
                                        results.current_page >= results.last_page
                                    }
                                    onClick={() => go(results.current_page + 1)}
                                >
                                    التالي
                                </Button>
                            </div>
                        </nav>
                    </>
                )}
                {searched && !card && (!results || results.data.length === 0) && (
                    <EmptyState title={emptyTitle(kind)} />
                )}
            </div>
        </AppLayout>
    );
}
