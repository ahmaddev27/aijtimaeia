import { useDeferredValue, useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { PageTabs, tabId, tabPanelId } from '@/components/page-tabs';
import { Input } from '@/components/ui/input';
import {
    filterRows,
    indexRows,
    RESULT_TABS,
    tabCount,
} from '@/lib/sheet-check';
import type { ResultTab, SheetCheckRow, SheetSummary } from '@/lib/sheet-check';
import { ResultList } from './result-list';
import type { ChoiceProps } from './result-list';

export const PAGE_SIZE = 50;

const ID_PREFIX = 'sheet-result';

type Props = ChoiceProps & {
    rows: SheetCheckRow[];
    summary: SheetSummary;
};

export function Results({ rows, summary, ...choiceProps }: Props) {
    const [tab, setTab] = useState<ResultTab>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const deferredQuery = useDeferredValue(query);
    const indexed = useMemo(() => indexRows(rows), [rows]);
    const filtered = useMemo(
        () => filterRows(indexed, tab, deferredQuery),
        [indexed, tab, deferredQuery],
    );
    const lastPage = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const current = Math.min(page, lastPage);
    // The same array between renders: the phone cards start over only when the page really changes.
    const shown = useMemo(
        () => filtered.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE),
        [filtered, current],
    );

    return (
        <section aria-label="أسماء الملف" className="space-y-3">
            <PageTabs
                label="تصفية حسب النتيجة"
                idPrefix={ID_PREFIX}
                active={tab}
                tabs={RESULT_TABS.map((item) => ({
                    ...item,
                    count: tabCount(summary, item.key),
                }))}
                onChange={(key) => {
                    setTab(key as ResultTab);
                    setPage(1);
                }}
            />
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
            <div
                role="tabpanel"
                id={tabPanelId(ID_PREFIX, tab)}
                aria-labelledby={tabId(ID_PREFIX, tab)}
                className="space-y-3"
            >
                {filtered.length === 0 ? (
                    <EmptyState kind="filtered" title="لا توجد نتائج هنا" />
                ) : (
                    <>
                        <ResultList rows={shown} {...choiceProps} />
                        <ListPager
                            noun="النتائج"
                            total={filtered.length}
                            page={current}
                            lastPage={lastPage}
                            onPage={setPage}
                        />
                    </>
                )}
            </div>
        </section>
    );
}
