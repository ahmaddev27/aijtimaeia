import { useDeferredValue, useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { Input } from '@/components/ui/input';
import { filterStructureRows, indexStructureRows } from '@/lib/structure-check';
import type {
    StructureCheckResponse,
    StructureFilter,
} from '@/lib/structure-check';
import { ResultList } from './result-list';
import { Summary } from './summary';

export const PAGE_SIZE = 50;

type Props = { response: StructureCheckResponse; version: number };

/** The counts, which are also the filters, above the rows they filter. */
export function Results({ response, version }: Props) {
    const [filter, setFilter] = useState<StructureFilter>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const deferredQuery = useDeferredValue(query);
    const indexed = useMemo(
        () => indexStructureRows(response.rows),
        [response.rows],
    );
    const filtered = useMemo(
        () => filterStructureRows(indexed, filter, deferredQuery),
        [indexed, filter, deferredQuery],
    );
    const lastPage = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const current = Math.min(page, lastPage);
    // The same array between renders: the phone cards start over only when the page really changes.
    const shown = useMemo(
        () => filtered.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE),
        [filtered, current],
    );

    return (
        <>
            <Summary
                response={response}
                version={version}
                filter={filter}
                onFilter={(next) => {
                    setFilter(next);
                    setPage(1);
                }}
            />
            <section aria-label="أسطر الملف" className="space-y-3">
                <Input
                    type="search"
                    value={query}
                    aria-label="ابحث بالاسم أو الرقم"
                    placeholder="ابحث بالاسم أو الرقم"
                    className="min-h-11 md:max-w-sm"
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setPage(1);
                    }}
                />
                {filtered.length === 0 ? (
                    <EmptyState kind="filtered" title="لا توجد نتائج هنا" />
                ) : (
                    <>
                        <ResultList rows={shown} />
                        <ListPager
                            noun="النتائج"
                            total={filtered.length}
                            page={current}
                            lastPage={lastPage}
                            onPage={setPage}
                        />
                    </>
                )}
            </section>
        </>
    );
}
